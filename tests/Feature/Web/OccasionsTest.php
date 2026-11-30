<?php

declare(strict_types=1);

use App\Enums\OccasionPaymentStatus;
use App\Enums\OccasionRequestStatus;
use App\Enums\UserRole;
use App\Models\OccasionRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

it('lets a signed-out visitor open the flow', function (): void {
    // Filling it is public; only paying the deposit needs an account.
    $this->get('/occasions')
        ->assertOk()
        ->assertSee('وش نحتفل فيه؟', false)
        ->assertSee('ثيم ألوان المناسبة', false)
        ->assertSee('عربون بدء التخطيط', false);
});

it('offers the same catalogue the app offers', function (): void {
    $page = $this->get('/occasions')->assertOk();

    // Rendered into the Alpine config via @js, so keys appear as \u0022key\u0022.
    foreach (['home_types', 'themes', 'guest_ranges', 'items'] as $group) {
        foreach (array_keys(config("occasions.{$group}")) as $key) {
            $page->assertSee('\\u0022'.$key.'\\u0022', false);
        }
    }
});

it('shows the occasions card on the home page', function (): void {
    $this->get('/')
        ->assertOk()
        ->assertSee('خدمة المناسبات', false)
        ->assertSee('/occasions', false);
});

describe('admin queue', function (): void {
    it('lists leads with the guest\'s phone so the team can call', function (): void {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $guest = User::factory()->create(['name' => 'Nasser', 'phone' => '966500000001']);

        OccasionRequest::create([
            'user_id' => $guest->id,
            'occasion_type' => 'wedding',
            'details' => ['guests' => 300, 'needs' => ['coffee'], 'venue_status' => 'help'],
            'status' => OccasionRequestStatus::New,
        ]);

        $this->actingAs($admin, 'api')
            ->get('/admin/occasion-requests')
            ->assertOk()
            ->assertSee('Nasser')
            ->assertSee('966500000001')
            // Stored keys are rendered as readable labels, not raw keys.
            ->assertSee('صبّابين', false)
            ->assertSee('ساعدوني في إيجاد مكان', false);
    });

    it('moves a lead along the pipeline', function (): void {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $request = OccasionRequest::create([
            'user_id' => User::factory()->create()->id,
            'occasion_type' => 'birthday',
            'details' => ['guests' => 20],
            'status' => OccasionRequestStatus::New,
        ]);

        $this->actingAs($admin, 'api')
            ->post("/admin/occasion-requests/{$request->id}/status", ['status' => 'ongoing'])
            ->assertRedirect();

        expect($request->fresh()->status)->toBe(OccasionRequestStatus::Ongoing);
    });

    it('filters the queue by status', function (): void {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $guest = User::factory()->create();

        OccasionRequest::create([
            'user_id' => $guest->id, 'occasion_type' => 'wedding',
            'details' => ['guests' => 300], 'status' => OccasionRequestStatus::New,
        ]);
        OccasionRequest::create([
            'user_id' => $guest->id, 'occasion_type' => 'graduation',
            'details' => ['guests' => 40], 'status' => OccasionRequestStatus::Completed,
        ]);

        $this->actingAs($admin, 'api')
            ->get('/admin/occasion-requests?status=completed')
            ->assertOk()
            ->assertSee('تخرّج', false)
            ->assertDontSee('زواج', false);
    });

    it('hides unpaid requests from the team — occasions are a paid service', function (): void {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $guest = User::factory()->create(['name' => 'Unpaid Guest']);
        $payer = User::factory()->create(['name' => 'Paid Guest']);

        OccasionRequest::create([
            'user_id' => $guest->id, 'occasion_type' => 'birthday', 'details' => ['guests' => 20],
            'status' => OccasionRequestStatus::New, 'payment_status' => OccasionPaymentStatus::AwaitingDeposit, 'deposit_amount' => 40000,
        ]);
        OccasionRequest::create([
            'user_id' => $payer->id, 'occasion_type' => 'graduation', 'details' => ['guests' => 40],
            'status' => OccasionRequestStatus::New, 'payment_status' => OccasionPaymentStatus::DepositPaid, 'deposit_amount' => 40000,
        ]);

        $this->actingAs($admin, 'api')
            ->get('/admin/occasion-requests')
            ->assertOk()
            ->assertSee('Paid Guest')
            ->assertDontSee('Unpaid Guest');

        // Not even when asking for them explicitly.
        $this->actingAs($admin, 'api')
            ->get('/admin/occasion-requests?payment=awaiting_deposit')
            ->assertOk()
            ->assertDontSee('Unpaid Guest');
    });

    it('will not move an unpaid request along the pipeline', function (): void {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $request = OccasionRequest::create([
            'user_id' => User::factory()->create()->id, 'occasion_type' => 'birthday', 'details' => ['guests' => 20],
            'status' => OccasionRequestStatus::New, 'payment_status' => OccasionPaymentStatus::AwaitingDeposit, 'deposit_amount' => 40000,
        ]);

        $this->actingAs($admin, 'api')
            ->post("/admin/occasion-requests/{$request->id}/status", ['status' => 'ongoing'])
            ->assertSessionHasErrors('status');

        expect($request->fresh()->status)->toBe(OccasionRequestStatus::New);
    });

    it('keeps the queue away from non-admins', function (): void {
        $this->actingAs(User::factory()->create(), 'api')
            ->get('/admin/occasion-requests')
            ->assertRedirect();
    });
});

it('tracks occasion requests on the bookings page', function (): void {
    // The wizard's confirmation promises «متابعة طلبك في صفحة الحجوزات» —
    // this is that page holding up its end.
    $me = User::factory()->create();

    $page = $this->actingAs($me, 'api')->get('/trips')->assertOk();

    $page->assertSee('طلبات المناسبات', false)   // section heading
        ->assertSee('loadOccasions()', false)     // fetch is wired into x-init
        ->assertSee('/api/occasion-requests', false)
        // The catalogue is inlined so a stored key renders as a label + emoji.
        ->assertSee('birthday', false);
});

it('shows a guest the sign-in prompt on the bookings page', function (): void {
    $this->get('/trips')
        ->assertOk()
        ->assertDontSee('loadOccasions()', false);
});

describe('deposit on the web', function (): void {
    beforeEach(function (): void {
        Mail::fake();
        config()->set('occasions.deposit.amount_sar', 400);
    });

    /** Moyasar: create → inv_web (initiated); fetch → $status; cancel needs PUT. */
    function fakeWebMoyasar(string $status = 'initiated'): void
    {
        Http::fake([
            'api.moyasar.com/v1/invoices/*/cancel' => fn (HttpRequest $r) => $r->method() === 'PUT'
                ? Http::response(['id' => 'inv_web', 'status' => 'canceled', 'amount' => 40000, 'metadata' => []])
                : Http::response([], 404),
            'api.moyasar.com/v1/invoices/*' => Http::response([
                'id' => 'inv_web', 'status' => $status, 'amount' => 40000,
                'url' => 'https://checkout.moyasar.com/invoices/inv_web', 'metadata' => [],
                'payments' => $status === 'paid'
                    ? [['id' => 'pay_web', 'status' => 'paid', 'amount' => 40000, 'refunded' => 0, 'source' => ['type' => 'mada']]]
                    : [],
            ]),
            'api.moyasar.com/v1/invoices' => Http::response([
                'id' => 'inv_web', 'status' => 'initiated', 'amount' => 40000,
                'url' => 'https://checkout.moyasar.com/invoices/inv_web', 'metadata' => [],
            ]),
            '*' => Http::response([], 200),
        ]);
    }

    function webPlan(): array
    {
        return [
            'occasion_type' => 'birthday',
            'needs' => [],
            'guests' => 26,
            'venue_status' => 'help',
            'color_theme' => 'pink',
            'event_date' => now()->addDays(20)->toDateString(),
            'items' => ['stand', 'cake'],
            'estimate_min' => 850,
            'estimate_max' => 2300,
        ];
    }

    function awaitingWebDeposit(User $user): OccasionRequest
    {
        return OccasionRequest::query()->create([
            'user_id' => $user->id,
            'occasion_type' => 'birthday',
            'details' => ['guests' => 26],
            'status' => OccasionRequestStatus::New,
            'payment_status' => OccasionPaymentStatus::AwaitingDeposit,
            'deposit_amount' => 40000,
            'payment_id' => 'inv_web',
            'payment_url' => 'https://checkout.moyasar.com/invoices/inv_web',
        ]);
    }

    it('saves the request and returns Moyasar\'s page, with Moyasar sending the payer back to the web', function (): void {
        fakeWebMoyasar();
        $user = User::factory()->create();

        $res = $this->actingAs($user, 'api')->postJson('/occasions/requests', webPlan())
            ->assertOk()
            ->assertJsonPath('payment_url', 'https://checkout.moyasar.com/invoices/inv_web')
            ->assertJsonPath('request.payment_status', 'awaiting_deposit')
            ->assertJsonPath('request.color_theme', 'pink');

        $request = OccasionRequest::query()->sole();
        expect($request->items)->toBe(['stand', 'cake'])
            ->and($res->json('status_url'))->toBe(route('occasions.status', $request));

        // Not the app's WebView markers — the web's own status page.
        Http::assertSent(fn (HttpRequest $r): bool => $r->url() === 'https://api.moyasar.com/v1/invoices'
            && $r['success_url'] === route('occasions.status', $request)
            && $r['back_url'] === route('occasions.status', ['occasionRequest' => $request, 'back' => 1]));
    });

    it('needs an account to send the request', function (): void {
        $this->postJson('/occasions/requests', webPlan())->assertUnauthorized();
        expect(OccasionRequest::query()->count())->toBe(0);
    });

    it('re-opens payment for the same request after the guest left Moyasar', function (): void {
        fakeWebMoyasar('initiated');
        $user = User::factory()->create();
        $request = awaitingWebDeposit($user);

        $this->actingAs($user, 'api')->postJson("/occasions/requests/{$request->id}/pay")
            ->assertOk()
            ->assertJsonPath('payment_url', 'https://checkout.moyasar.com/invoices/inv_web');

        expect(OccasionRequest::query()->count())->toBe(1);
        Http::assertSent(fn (HttpRequest $r): bool => $r->method() === 'PUT' && str_ends_with($r->url(), '/cancel'));
    });

    it('keeps other guests away from a request', function (): void {
        fakeWebMoyasar();
        $request = awaitingWebDeposit(User::factory()->create());
        $stranger = User::factory()->create();

        $this->actingAs($stranger, 'api')->postJson("/occasions/requests/{$request->id}/pay")->assertForbidden();
        $this->actingAs($stranger, 'api')->get("/occasions/requests/{$request->id}")->assertForbidden();
    });

    it('shows "not completed" with a pay button when the guest backed out', function (): void {
        fakeWebMoyasar('initiated');
        $user = User::factory()->create();
        $request = awaitingWebDeposit($user);

        $this->actingAs($user, 'api')->get("/occasions/requests/{$request->id}?back=1")
            ->assertOk()
            ->assertSee('\\u0022state\\u0022:\\u0022unpaid\\u0022', false)
            ->assertSee('ادفع العربون', false);
    });

    it('shows the deposit as received when it was paid just before backing out', function (): void {
        fakeWebMoyasar('paid');
        $user = User::factory()->create();
        $request = awaitingWebDeposit($user);

        $this->actingAs($user, 'api')->get("/occasions/requests/{$request->id}?back=1")
            ->assertOk()
            ->assertSee('\\u0022state\\u0022:\\u0022paid\\u0022', false);

        expect($request->fresh()->payment_status)->toBe(OccasionPaymentStatus::DepositPaid);
    });

    it('polls when the guest comes back straight after paying', function (): void {
        fakeWebMoyasar('initiated');
        $user = User::factory()->create();
        $request = awaitingWebDeposit($user);

        $this->actingAs($user, 'api')->get("/occasions/requests/{$request->id}?id=inv_web&status=paid")
            ->assertOk()
            ->assertSee('\\u0022state\\u0022:\\u0022checking\\u0022', false);
    });

    it('offers to pay an unpaid deposit from the bookings page', function (): void {
        $this->actingAs(User::factory()->create(), 'api')->get('/trips')
            ->assertOk()
            ->assertSee('payOccasion(o)', false);
    });
});
