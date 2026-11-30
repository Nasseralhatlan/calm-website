<?php

declare(strict_types=1);

use App\Enums\OccasionPaymentStatus;
use App\Enums\OccasionRequestStatus;
use App\Enums\UserRole;
use App\Mail\OwnerAlert;
use App\Models\FinancialDocument;
use App\Models\OccasionRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Mail::fake();
    config()->set('owner.emails', ['events@calmapp.co']);
    config()->set('occasions.deposit.amount_sar', 400);
});

/**
 * Fake Moyasar: creating an invoice returns `inv_new`; fetching any invoice
 * returns the given status/amount. Cancel (PUT only, like the real API — a
 * POST 404s) and refund always succeed.
 */
function fakeDepositMoyasar(string $fetchStatus = 'initiated', int $fetchAmount = 40000, string $fetchId = 'inv_occ'): void
{
    Http::fake([
        'api.moyasar.com/v1/invoices/*/cancel' => fn (HttpRequest $r) => $r->method() === 'PUT'
            ? Http::response(['id' => $fetchId, 'status' => 'canceled', 'amount' => $fetchAmount, 'metadata' => []])
            : Http::response(['type' => 'not_found'], 404),
        'api.moyasar.com/v1/invoices/*' => Http::response([
            'id' => $fetchId, 'status' => $fetchStatus, 'amount' => $fetchAmount,
            'url' => "https://checkout.moyasar.com/invoices/{$fetchId}", 'metadata' => [],
            'payments' => $fetchStatus === 'paid'
                ? [['id' => 'pay_occ', 'status' => 'paid', 'amount' => $fetchAmount, 'refunded' => 0, 'source' => ['type' => 'mada']]]
                : [],
        ]),
        'api.moyasar.com/v1/invoices' => Http::response([
            'id' => 'inv_new', 'status' => 'initiated', 'amount' => 40000,
            'url' => 'https://checkout.moyasar.com/invoices/inv_new', 'metadata' => [],
        ]),
        'api.moyasar.com/v1/payments/*/refund' => Http::response([
            'id' => 'pay_occ', 'status' => 'refunded', 'amount' => $fetchAmount, 'refunded' => $fetchAmount,
        ]),
        '*' => Http::response([], 200),
    ]);
}

function planPayload(array $overrides = []): array
{
    return array_merge([
        'occasion_type' => 'birthday',
        'needs' => [],
        'guests' => 20,
        'color_theme' => 'pink',
        'event_date' => now()->addDays(10)->toDateString(),
        'items' => ['stand', 'cake'],
        'estimate_min' => 1500,
        'estimate_max' => 2500,
        // The app sends this; it must be ignored.
        'deposit_sar' => 1,
    ], $overrides);
}

/** A request already awaiting its deposit on invoice `inv_occ`. */
function awaitingDeposit(User $user, array $attrs = []): OccasionRequest
{
    return OccasionRequest::query()->create(array_merge([
        'user_id' => $user->id,
        'occasion_type' => 'birthday',
        'details' => ['guests' => 20],
        'status' => OccasionRequestStatus::New,
        'payment_status' => OccasionPaymentStatus::AwaitingDeposit,
        'deposit_amount' => 40000,
        'payment_id' => 'inv_occ',
        'payment_url' => 'https://checkout.moyasar.com/invoices/inv_occ',
    ], $attrs));
}

function adminUser(): User
{
    return User::factory()->create(['role' => UserRole::Admin]);
}

describe('creating a request', function (): void {
    it('saves the plan, awaits the deposit and returns a payment page', function (): void {
        fakeDepositMoyasar();
        $user = User::factory()->create();

        $this->actingAs($user, 'api')
            ->postJson('/api/occasion-requests', planPayload())
            ->assertCreated()
            ->assertJsonPath('data.payment_status', 'awaiting_deposit')
            ->assertJsonPath('data.deposit_amount', 400)
            ->assertJsonPath('data.payment_url', 'https://checkout.moyasar.com/invoices/inv_new')
            ->assertJsonPath('data.color_theme', 'pink')
            ->assertJsonPath('data.items', ['stand', 'cake'])
            ->assertJsonPath('data.estimate_min', 1500)
            ->assertJsonPath('data.estimate_max', 2500)
            ->assertJsonPath('data.event_date', now()->addDays(10)->toDateString());

        $request = OccasionRequest::sole();
        expect($request->deposit_amount)->toBe(40000)
            ->and($request->payment_id)->toBe('inv_new');

        // The deposit comes from config (not the app's deposit_sar), and the
        // invoice carries our id plus the same return pages as bookings.
        Http::assertSent(function (HttpRequest $http) use ($request): bool {
            return $http->url() === 'https://api.moyasar.com/v1/invoices'
                && $http['amount'] === 40000
                && $http['metadata[occasion_request_id]'] === $request->id
                && str_contains((string) $http['success_url'], 'calm-after-payment')
                && str_contains((string) $http['back_url'], 'calm-back-payment');
        });
    });

    it('keeps the lead when Moyasar is down', function (): void {
        Http::fake([
            'api.moyasar.com/*' => Http::response(['message' => 'down'], 500),
            '*' => Http::response([], 200),
        ]);
        $user = User::factory()->create();

        $this->actingAs($user, 'api')
            ->postJson('/api/occasion-requests', planPayload())
            ->assertCreated()
            ->assertJsonPath('data.payment_status', 'awaiting_deposit')
            ->assertJsonPath('data.payment_url', null);

        expect(OccasionRequest::count())->toBe(1);
    });

    it('rejects an unknown theme, an empty item list, an unknown item and a past date', function (array $bad, string $field): void {
        fakeDepositMoyasar();

        $this->actingAs(User::factory()->create(), 'api')
            ->postJson('/api/occasion-requests', planPayload($bad))
            ->assertStatus(422)
            ->assertJsonStructure(['data' => ['errors' => [$field]]]);

        expect(OccasionRequest::count())->toBe(0);
    })->with([
        'theme' => [['color_theme' => 'green'], 'color_theme'],
        'no items' => [['items' => []], 'items'],
        'bad item' => [['items' => ['balloons']], 'items.0'],
        'past date' => [['event_date' => now()->subDay()->toDateString()], 'event_date'],
        'estimate range' => [['estimate_min' => 3000, 'estimate_max' => 1000], 'estimate_max'],
    ]);

    it('lists the payment fields on each row', function (): void {
        $user = User::factory()->create();
        awaitingDeposit($user);

        $this->actingAs($user, 'api')
            ->getJson('/api/occasion-requests')
            ->assertOk()
            ->assertJsonPath('data.items.0.payment_status', 'awaiting_deposit')
            ->assertJsonPath('data.items.0.deposit_amount', 400)
            ->assertJsonPath('data.items.0.payment_url', 'https://checkout.moyasar.com/invoices/inv_occ');
    });

    it('returns null payment fields on requests made before deposits existed', function (): void {
        $user = User::factory()->create();
        OccasionRequest::query()->create([
            'user_id' => $user->id, 'occasion_type' => 'wedding', 'details' => [], 'status' => OccasionRequestStatus::New,
        ]);

        $this->actingAs($user, 'api')
            ->getJson('/api/occasion-requests')
            ->assertOk()
            ->assertJsonPath('data.items.0.payment_status', null)
            ->assertJsonPath('data.items.0.payment_url', null);
    });
});

describe('payment status', function (): void {
    it('marks the deposit paid, issues a receipt and alerts the team', function (): void {
        fakeDepositMoyasar('paid');
        $user = User::factory()->create();
        $request = awaitingDeposit($user);

        $this->actingAs($user, 'api')
            ->getJson("/api/occasion-requests/{$request->id}/payment-status")
            ->assertOk()
            ->assertJsonPath('data.payment_status', 'deposit_paid')
            ->assertJsonPath('data.payment_url', null);

        $request->refresh();
        expect($request->deposit_paid_at)->not->toBeNull()
            ->and($request->payment_method)->toBe('mada');

        $receipt = FinancialDocument::sole();
        expect($receipt->document_subtype)->toBe(FinancialDocument::OCCASION_DEPOSIT_RECEIPT)
            ->and($receipt->source_type)->toBe('occasion_request')
            ->and($receipt->buyer_id)->toBe($user->id)
            ->and($receipt->total_amount)->toBe(40000);

        Mail::assertQueued(OwnerAlert::class, 1);

        // Polling again changes nothing: one receipt, one alert.
        $this->actingAs($user, 'api')->getJson("/api/occasion-requests/{$request->id}/payment-status")->assertOk();
        expect(FinancialDocument::count())->toBe(1);
        Mail::assertQueued(OwnerAlert::class, 1);
    });

    it('stays awaiting while the guest has not paid', function (): void {
        fakeDepositMoyasar('initiated');
        $user = User::factory()->create();
        $request = awaitingDeposit($user);

        $this->actingAs($user, 'api')
            ->getJson("/api/occasion-requests/{$request->id}/payment-status")
            ->assertOk()
            ->assertJsonPath('data.payment_status', 'awaiting_deposit')
            ->assertJsonPath('data.payment_url', 'https://checkout.moyasar.com/invoices/inv_occ');
    });

    it('refunds and does not accept a payment of the wrong amount', function (): void {
        fakeDepositMoyasar('paid', 100);
        $user = User::factory()->create();
        $request = awaitingDeposit($user);

        $this->actingAs($user, 'api')
            ->getJson("/api/occasion-requests/{$request->id}/payment-status")
            ->assertOk()
            ->assertJsonPath('data.payment_status', 'awaiting_deposit');

        Http::assertSent(fn (HttpRequest $http): bool => str_ends_with($http->url(), '/payments/pay_occ/refund'));
        expect(FinancialDocument::count())->toBe(0);
    });

    it('hides another guest\'s request', function (): void {
        fakeDepositMoyasar('paid');
        $request = awaitingDeposit(User::factory()->create());

        $this->actingAs(User::factory()->create(), 'api')
            ->getJson("/api/occasion-requests/{$request->id}/payment-status")
            ->assertForbidden();

        $this->actingAs(User::factory()->create(), 'api')
            ->postJson("/api/occasion-requests/{$request->id}/pay-deposit")
            ->assertForbidden();
    });
});

describe('webhook', function (): void {
    it('marks the deposit paid from the occasion id in the metadata', function (): void {
        fakeDepositMoyasar('paid');
        $request = awaitingDeposit(User::factory()->create());

        $this->postJson('/api/payments/moyasar/webhook', [
            'type' => 'payment_paid',
            'data' => ['id' => 'pay_occ', 'metadata' => ['occasion_request_id' => $request->id]],
        ])->assertOk();

        expect($request->refresh()->payment_status)->toBe(OccasionPaymentStatus::DepositPaid);
    });

    it('finds the request by invoice id when there is no metadata', function (): void {
        fakeDepositMoyasar('paid');
        $request = awaitingDeposit(User::factory()->create());

        $this->postJson('/api/payments/moyasar/webhook', [
            'type' => 'payment_paid',
            'data' => ['id' => 'pay_occ', 'invoice_id' => 'inv_occ'],
        ])->assertOk();

        expect($request->refresh()->payment_status)->toBe(OccasionPaymentStatus::DepositPaid);
    });

    it('rejects a deposit webhook with the wrong secret', function (): void {
        config(['moyasar.webhook_secret' => 'top-secret']);
        fakeDepositMoyasar('paid');
        $request = awaitingDeposit(User::factory()->create());

        $this->postJson('/api/payments/moyasar/webhook', [
            'secret_token' => 'wrong',
            'data' => ['metadata' => ['occasion_request_id' => $request->id]],
        ])->assertStatus(401);

        expect($request->refresh()->payment_status)->toBe(OccasionPaymentStatus::AwaitingDeposit);
    });
});

describe('pay-deposit', function (): void {
    it('closes the open page and returns a fresh one', function (): void {
        fakeDepositMoyasar('initiated');
        $user = User::factory()->create();
        $request = awaitingDeposit($user);

        $this->actingAs($user, 'api')
            ->postJson("/api/occasion-requests/{$request->id}/pay-deposit")
            ->assertOk()
            ->assertJsonPath('data.payment_url', 'https://checkout.moyasar.com/invoices/inv_new');

        Http::assertSent(fn (HttpRequest $http): bool => str_ends_with($http->url(), '/invoices/inv_occ/cancel'));
        expect($request->refresh()->payment_id)->toBe('inv_new');
    });

    it('settles a page that was already paid instead of charging again', function (): void {
        fakeDepositMoyasar('paid');
        $user = User::factory()->create();
        $request = awaitingDeposit($user);

        $this->actingAs($user, 'api')
            ->postJson("/api/occasion-requests/{$request->id}/pay-deposit")
            ->assertOk()
            ->assertJsonPath('data.payment_status', 'deposit_paid')
            ->assertJsonPath('data.payment_url', null);

        Http::assertNotSent(fn (HttpRequest $http): bool => $http->url() === 'https://api.moyasar.com/v1/invoices');
    });

    it('refuses once the deposit is paid', function (): void {
        fakeDepositMoyasar();
        $user = User::factory()->create();
        $request = awaitingDeposit($user, ['payment_status' => OccasionPaymentStatus::DepositPaid]);

        $this->actingAs($user, 'api')
            ->postJson("/api/occasion-requests/{$request->id}/pay-deposit")
            ->assertStatus(422);

        Http::assertNothingSent();
    });

    it('opens a page when the first one was never created', function (): void {
        fakeDepositMoyasar();
        $user = User::factory()->create();
        $request = awaitingDeposit($user, ['payment_id' => null, 'payment_url' => null]);

        $this->actingAs($user, 'api')
            ->postJson("/api/occasion-requests/{$request->id}/pay-deposit")
            ->assertOk()
            ->assertJsonPath('data.payment_url', 'https://checkout.moyasar.com/invoices/inv_new');
    });
});

describe('finance documents', function (): void {
    it('lists the deposit receipt for the guest, filterable by request', function (): void {
        fakeDepositMoyasar('paid');
        $user = User::factory()->create();
        $request = awaitingDeposit($user);
        $this->actingAs($user, 'api')->getJson("/api/occasion-requests/{$request->id}/payment-status");

        $this->actingAs($user, 'api')
            ->getJson("/api/finance-documents?occasion_request_id={$request->id}")
            ->assertOk()
            ->assertJsonPath('data.items.0.document_subtype', 'occasion_deposit_receipt')
            ->assertJsonPath('data.items.0.occasion_request_id', $request->id)
            ->assertJsonPath('data.items.0.total_amount', 40000);
    });
});

describe('admin', function (): void {
    it('marks a paid deposit as fully paid with a final price', function (): void {
        $request = awaitingDeposit(User::factory()->create(), ['payment_status' => OccasionPaymentStatus::DepositPaid]);

        $this->actingAs(adminUser(), 'api')
            ->post("/admin/occasion-requests/{$request->id}/fully-paid", ['final_price' => '2350.50'])
            ->assertRedirect();

        $request->refresh();
        expect($request->payment_status)->toBe(OccasionPaymentStatus::FullyPaid)
            ->and($request->fully_paid_at)->not->toBeNull()
            ->and($request->final_price)->toBe(235050);
    });

    it('will not mark a request fully paid before its deposit', function (): void {
        $request = awaitingDeposit(User::factory()->create());

        $this->actingAs(adminUser(), 'api')
            ->post("/admin/occasion-requests/{$request->id}/fully-paid")
            ->assertSessionHasErrors('payment');

        expect($request->refresh()->payment_status)->toBe(OccasionPaymentStatus::AwaitingDeposit);
    });

    it('refunds the deposit through Moyasar and records it', function (): void {
        fakeDepositMoyasar('paid');
        $request = awaitingDeposit(User::factory()->create(), ['payment_status' => OccasionPaymentStatus::DepositPaid]);

        $this->actingAs(adminUser(), 'api')
            ->post("/admin/occasion-requests/{$request->id}/refund-deposit")
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        Http::assertSent(fn (HttpRequest $http): bool => str_ends_with($http->url(), '/payments/pay_occ/refund'));

        $request->refresh();
        expect($request->payment_status)->toBe(OccasionPaymentStatus::Refunded)
            ->and($request->refunded_at)->not->toBeNull()
            ->and(FinancialDocument::sole()->document_subtype)->toBe(FinancialDocument::OCCASION_DEPOSIT_REFUND);
    });

    it('will not refund once fully paid', function (): void {
        fakeDepositMoyasar('paid');
        $request = awaitingDeposit(User::factory()->create(), ['payment_status' => OccasionPaymentStatus::FullyPaid]);

        $this->actingAs(adminUser(), 'api')
            ->post("/admin/occasion-requests/{$request->id}/refund-deposit")
            ->assertSessionHasErrors('payment');

        Http::assertNothingSent();
        expect($request->refresh()->payment_status)->toBe(OccasionPaymentStatus::FullyPaid);
    });

    it('keeps the request unchanged when Moyasar refuses the refund', function (): void {
        Http::fake([
            'api.moyasar.com/*' => Http::response(['message' => 'nope'], 500),
            '*' => Http::response([], 200),
        ]);
        $request = awaitingDeposit(User::factory()->create(), ['payment_status' => OccasionPaymentStatus::DepositPaid]);

        $this->actingAs(adminUser(), 'api')
            ->post("/admin/occasion-requests/{$request->id}/refund-deposit")
            ->assertSessionHasErrors('payment');

        expect($request->refresh()->payment_status)->toBe(OccasionPaymentStatus::DepositPaid);
    });

    it('blocks non-admins from the money actions', function (): void {
        $request = awaitingDeposit(User::factory()->create(), ['payment_status' => OccasionPaymentStatus::DepositPaid]);
        $guest = User::factory()->create();

        // The admin area bounces non-admins away (redirect) before any action runs.
        $this->actingAs($guest, 'api')->post("/admin/occasion-requests/{$request->id}/fully-paid")->assertRedirect();
        $this->actingAs($guest, 'api')->post("/admin/occasion-requests/{$request->id}/refund-deposit")->assertRedirect();

        expect($request->refresh()->payment_status)->toBe(OccasionPaymentStatus::DepositPaid);
        Http::assertNothingSent();
    });

    it('shows the deposit and plan on the queue, filterable by payment stage', function (): void {
        $user = User::factory()->create(['name' => 'Sara']);
        awaitingDeposit($user, [
            'payment_status' => OccasionPaymentStatus::DepositPaid,
            'deposit_paid_at' => now(),
            'color_theme' => 'lavender',
            'items' => ['venue'],
            'event_date' => now()->addDays(5)->toDateString(),
        ]);

        $this->actingAs(adminUser(), 'api')
            ->get('/admin/occasion-requests?payment=deposit_paid')
            ->assertOk()
            ->assertSee('Sara')
            ->assertSee('تنسيق المكان', false)
            ->assertSee('استرداد العربون', false);

        $this->actingAs(adminUser(), 'api')
            ->get('/admin/occasion-requests?payment=fully_paid')
            ->assertOk()
            ->assertDontSee('Sara');
    });
});

it('reopens the payment page after the guest closed it (cancels the old invoice with PUT)', function (): void {
    fakeDepositMoyasar('initiated');
    $user = User::factory()->create();
    $request = awaitingDeposit($user);

    $this->actingAs($user, 'api')
        ->postJson("/api/occasion-requests/{$request->id}/pay-deposit")
        ->assertOk()
        ->assertJsonPath('data.payment_url', 'https://checkout.moyasar.com/invoices/inv_new');

    Http::assertSent(fn (HttpRequest $r): bool => $r->method() === 'PUT'
        && str_ends_with($r->url(), 'invoices/inv_occ/cancel'));
});

it('shows an unpaid request to the guest as awaiting its deposit, not as new', function (): void {
    fakeDepositMoyasar('initiated');
    $user = User::factory()->create();
    awaitingDeposit($user);

    $this->actingAs($user, 'api')->getJson('/api/occasion-requests')
        ->assertOk()
        ->assertJsonPath('data.items.0.status', 'new')
        ->assertJsonPath('data.items.0.status_label', OccasionPaymentStatus::AwaitingDeposit->label(true));
});
