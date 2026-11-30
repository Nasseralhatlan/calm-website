<?php

declare(strict_types=1);

namespace App\Services\Occasion;

use App\Enums\OccasionPaymentStatus;
use App\Integrations\Payment\MoyasarGateway;
use App\Integrations\Payment\MoyasarInvoice;
use App\Models\OccasionRequest;
use App\Services\Finance\FinancialDocumentService;
use App\Services\Notification\OwnerNotifier;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * The occasion deposit (عربون): a Moyasar hosted invoice the guest pays at the
 * end of the occasions flow. Moyasar is the source of truth — every state
 * change re-fetches the invoice, never trusting a client or a webhook body.
 *
 * No double charge: at most ONE payable invoice exists per request. A fresh
 * one (pay-deposit) is only created after the previous one is confirmed
 * closed at Moyasar, and settling runs under a row lock so a poll and a
 * webhook arriving together mark it paid once.
 *
 * The rest of the price is paid outside the app; an admin records that
 * (markFullyPaid) or refunds the deposit before it (refund).
 */
final class OccasionDepositService
{
    public function __construct(
        private readonly MoyasarGateway $gateway,
        private readonly FinancialDocumentService $documents,
        private readonly OwnerNotifier $owner,
    ) {}

    /** The deposit for new requests, in halalas. Always from config, never the app. */
    public function configuredDepositMinor(): int
    {
        return max(0, (int) config('occasions.deposit.amount_sar', 400)) * 100;
    }

    /**
     * Open the first hosted payment page for a just-created request. A
     * Moyasar failure must never cost us the lead: the request stays
     * awaiting_deposit with no payment_url, and the guest can retry from
     * My orders (pay-deposit).
     *
     * @param  array{success: string, back: string}|null  $returnUrls  Where Moyasar sends the payer.
     *                                                                 Null = the app's calm-after/back-payment pages.
     */
    public function start(OccasionRequest $request, ?array $returnUrls = null): OccasionRequest
    {
        try {
            $this->openInvoice($request, $returnUrls);
        } catch (RuntimeException $e) {
            Log::error('Occasion deposit payment init failed', ['occasion_request' => $request->id, 'error' => $e->getMessage()]);
        }

        return $request->refresh();
    }

    /**
     * A fresh payment page for a guest coming back from My orders. Settles a
     * payment that already went through instead of charging again, and closes
     * the previous page before opening a new one.
     *
     * @param  array{success: string, back: string}|null  $returnUrls  As in start().
     */
    public function restart(OccasionRequest $request, ?array $returnUrls = null): OccasionRequest
    {
        if (! $request->isAwaitingDeposit()) {
            throw ValidationException::withMessages([
                'payment' => __('The deposit for this request has already been paid.'),
            ]);
        }

        if ($request->payment_id !== null && ! $this->closePreviousInvoice($request)) {
            // Paid in the meantime — report that, never open a second page.
            return $request->refresh();
        }

        try {
            $this->openInvoice($request, $returnUrls);
        } catch (RuntimeException $e) {
            Log::error('Occasion deposit payment restart failed', ['occasion_request' => $request->id, 'error' => $e->getMessage()]);

            throw new HttpException(502, 'Could not start the payment. Please try again.');
        }

        return $request->refresh();
    }

    /**
     * Re-verify the deposit against Moyasar and settle it. Safe to call
     * repeatedly (the app polls every 2s) — no-ops once it's no longer
     * awaiting, and a Moyasar hiccup just means "check again".
     */
    public function checkPaymentStatus(OccasionRequest $request): OccasionRequest
    {
        if (! $request->isAwaitingDeposit() || $request->payment_id === null) {
            return $request;
        }

        try {
            $invoice = $this->gateway->fetchInvoice($request->payment_id);
        } catch (RuntimeException $e) {
            Log::warning('Occasion deposit status check failed', ['occasion_request' => $request->id, 'error' => $e->getMessage()]);

            return $request;
        }

        return $this->applyInvoice($request, $invoice);
    }

    /**
     * Admin: the rest of the price was paid outside the app. Only after the
     * deposit — a request still awaiting it may have a payable page open.
     *
     * @param  int|null  $finalPriceMinor  The agreed total in halalas, when the admin enters it.
     */
    public function markFullyPaid(OccasionRequest $request, ?int $finalPriceMinor): OccasionRequest
    {
        return DB::transaction(function () use ($request, $finalPriceMinor): OccasionRequest {
            $fresh = OccasionRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();

            if ($fresh->payment_status !== OccasionPaymentStatus::DepositPaid) {
                throw ValidationException::withMessages([
                    'payment' => __('Only a request with a paid deposit can be marked as fully paid.'),
                ]);
            }

            $fresh->update([
                'payment_status' => OccasionPaymentStatus::FullyPaid,
                'fully_paid_at' => now(),
                'final_price' => $finalPriceMinor,
            ]);

            return $fresh;
        });
    }

    /**
     * Admin: refund the deposit in full through Moyasar. Allowed only while
     * the deposit is paid and the request isn't fully paid yet. The Moyasar
     * refund is idempotent, so a double click or a retry after a crash never
     * refunds twice.
     */
    public function refund(OccasionRequest $request): OccasionRequest
    {
        if ($request->payment_status !== OccasionPaymentStatus::DepositPaid || $request->payment_id === null) {
            throw ValidationException::withMessages([
                'payment' => __('Only a paid deposit that is not fully paid yet can be refunded.'),
            ]);
        }

        // HTTP outside the row lock, like every other Moyasar call here.
        try {
            $this->gateway->refundInvoice($request->payment_id);
        } catch (RuntimeException $e) {
            Log::error('Occasion deposit refund failed', ['occasion_request' => $request->id, 'error' => $e->getMessage()]);

            throw ValidationException::withMessages([
                'payment' => __('Moyasar did not accept the refund. Nothing was changed — try again or refund from the Moyasar dashboard.'),
            ]);
        }

        $refunded = DB::transaction(function () use ($request): OccasionRequest {
            $fresh = OccasionRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();

            if ($fresh->payment_status === OccasionPaymentStatus::DepositPaid) {
                $fresh->update([
                    'payment_status' => OccasionPaymentStatus::Refunded,
                    'refunded_at' => now(),
                ]);
            } elseif ($fresh->payment_status !== OccasionPaymentStatus::Refunded) {
                // Marked fully paid between our check and the refund landing.
                Log::error('Occasion deposit refunded after the request moved on — check it by hand', [
                    'occasion_request' => $fresh->id, 'payment_status' => $fresh->payment_status?->value,
                ]);
            }

            return $fresh;
        });

        if ($refunded->payment_status === OccasionPaymentStatus::Refunded) {
            $this->documents->occasionDepositRefund($refunded);
        }

        return $refunded;
    }

    /**
     * Webhook entry, after the caller verified the secret and matched the
     * payload to this request. The body is ignored — we re-fetch.
     */
    public function handleWebhook(OccasionRequest $request): void
    {
        $this->checkPaymentStatus($request);
    }

    /**
     * Find the request a Moyasar webhook is about: the metadata id we put on
     * the invoice, else the invoice id. Null = not an occasion deposit.
     *
     * @param  array<string, mixed>  $payload
     */
    public function findForWebhook(array $payload): ?OccasionRequest
    {
        $id = data_get($payload, 'data.metadata.occasion_request_id') ?? data_get($payload, 'metadata.occasion_request_id');

        if (is_string($id)) {
            return OccasionRequest::query()->find($id);
        }

        $invoiceIds = array_values(array_filter(
            [data_get($payload, 'data.invoice_id'), data_get($payload, 'data.id')],
            'is_string',
        ));

        return $invoiceIds === []
            ? null
            : OccasionRequest::query()->whereIn('payment_id', $invoiceIds)->first();
    }

    /**
     * Create a hosted invoice for the snapshotted deposit and store it on the request.
     *
     * @param  array{success: string, back: string}|null  $returnUrls
     */
    private function openInvoice(OccasionRequest $request, ?array $returnUrls = null): void
    {
        $invoice = $this->gateway->createInvoice(
            amountMinor: (int) $request->deposit_amount,
            description: 'Occasion deposit — '.$request->occasion_type,
            callbackUrl: route('payments.moyasar.webhook'),
            metadata: [
                'occasion_request_id' => (string) $request->id,
                'guest_id' => (string) $request->user_id,
                'kind' => 'occasion_deposit',
            ],
            expiredAt: CarbonImmutable::now()->addMinutes(max(1, (int) config('occasions.deposit.invoice_minutes', 60))),
            // App: the same return pages as bookings (calm-after-payment /
            // calm-back-payment), which the WebView matches. Web: its own pages.
            successUrl: $returnUrls['success'] ?? null,
            backUrl: $returnUrls['back'] ?? null,
        );

        $request->update([
            'payment_id' => $invoice->id,
            'payment_url' => $invoice->url,
            'payment_response' => $invoice->raw,
        ]);
    }

    /**
     * Make sure the previous invoice can't be paid any more. True = closed,
     * safe to open a new one. False = it was paid (now settled). Throws when
     * we can't tell — opening a second payable page is never worth the risk.
     */
    private function closePreviousInvoice(OccasionRequest $request): bool
    {
        try {
            $invoice = $this->gateway->fetchInvoice((string) $request->payment_id);
        } catch (RuntimeException) {
            throw new HttpException(502, 'Could not reach the payment provider. Please try again.');
        }

        if ($invoice->isPaid()) {
            $this->applyInvoice($request, $invoice);

            return $request->refresh()->isAwaitingDeposit();
        }

        if (! $invoice->isPending()) {
            return true; // canceled / failed / expired — nothing payable left
        }

        try {
            $this->gateway->cancelInvoice($invoice->id);
        } catch (RuntimeException) {
            // The cancel can fail because it was paid a moment ago. Check again.
            try {
                $invoice = $this->gateway->fetchInvoice($invoice->id);
            } catch (RuntimeException) {
                throw new HttpException(502, 'Could not reach the payment provider. Please try again.');
            }

            if ($invoice->isPaid()) {
                $this->applyInvoice($request, $invoice);

                return $request->refresh()->isAwaitingDeposit();
            }

            if ($invoice->isPending()) {
                throw new HttpException(502, 'Could not close the previous payment page. Please try again.');
            }
        }

        return true;
    }

    /**
     * Apply a fetched invoice under a row lock, so a concurrent poll and
     * webhook can't both settle it. Side effects (receipt, team alert,
     * mismatch refund) run once, after the commit.
     */
    private function applyInvoice(OccasionRequest $request, MoyasarInvoice $invoice): OccasionRequest
    {
        $justPaid = false;
        $refundMismatch = false;

        $result = DB::transaction(function () use ($request, $invoice, &$justPaid, &$refundMismatch): OccasionRequest {
            $fresh = OccasionRequest::query()->whereKey($request->id)->lockForUpdate()->first();

            // Already settled, or an old invoice that is no longer current.
            if ($fresh === null || ! $fresh->isAwaitingDeposit() || $fresh->payment_id !== $invoice->id) {
                return $fresh ?? $request;
            }

            $fresh->payment_response = $invoice->raw;

            if ($invoice->isPaid()) {
                if ($invoice->amount !== (int) $fresh->deposit_amount) {
                    // Not the amount we asked for — never accept it, give it back.
                    Log::warning('Occasion deposit paid amount mismatch', [
                        'occasion_request' => $fresh->id, 'expected' => $fresh->deposit_amount, 'paid' => $invoice->amount,
                    ]);
                    $refundMismatch = true;
                    $fresh->payment_url = null;
                } else {
                    $fresh->payment_status = OccasionPaymentStatus::DepositPaid;
                    $fresh->payment_method = $invoice->paymentMethod();
                    $fresh->deposit_paid_at = CarbonImmutable::now();
                    $fresh->payment_url = null;
                    $justPaid = true;
                }
            } elseif (! $invoice->isPending()) {
                // Canceled / failed / expired: the page is dead. The app offers
                // pay-deposit for a fresh one.
                $fresh->payment_url = null;
            }

            $fresh->save();

            return $fresh;
        });

        if ($refundMismatch) {
            try {
                $this->gateway->refundInvoice($invoice->id);
                Log::warning('Occasion deposit mismatch payment auto-refunded', ['occasion_request' => $result->id]);
            } catch (RuntimeException $e) {
                Log::error('Occasion deposit mismatch refund FAILED — refund manually from the Moyasar dashboard', [
                    'occasion_request' => $result->id, 'invoice' => $invoice->id, 'error' => $e->getMessage(),
                ]);
            }
        }

        if ($justPaid) {
            $this->documents->occasionDepositReceipt($result);
            $this->owner->occasionDepositPaid($result->loadMissing('user'));
        }

        return $result;
    }
}
