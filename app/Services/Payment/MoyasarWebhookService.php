<?php

declare(strict_types=1);

namespace App\Services\Payment;

use App\Services\Booking\BookingService;
use App\Services\Occasion\OccasionDepositService;
use Illuminate\Support\Facades\Log;

/**
 * One Moyasar webhook URL serves every hosted invoice we create. This routes a
 * notification to its owner: an occasion deposit when the payload matches an
 * occasion request, otherwise the booking flow (unchanged behaviour). Neither
 * side trusts the body — both re-fetch the invoice from Moyasar.
 */
final class MoyasarWebhookService
{
    public function __construct(
        private readonly BookingService $bookings,
        private readonly OccasionDepositService $deposits,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public function handle(array $payload, ?string $providedSecret): void
    {
        $this->verifySecret($payload, $providedSecret);

        $occasionRequest = $this->deposits->findForWebhook($payload);

        if ($occasionRequest !== null) {
            $this->deposits->handleWebhook($occasionRequest);

            return;
        }

        $this->bookings->handleWebhook($payload, $providedSecret);
    }

    /**
     * Same rule as the booking flow: when a secret is configured, a call
     * without it is rejected before we look anything up.
     *
     * @param  array<string, mixed>  $payload
     */
    private function verifySecret(array $payload, ?string $providedSecret): void
    {
        $expected = config('moyasar.webhook_secret');

        if (empty($expected)) {
            if (app()->isProduction()) {
                Log::warning('Moyasar webhook signature verification is DISABLED — set MOYASAR_WEBHOOK_SECRET.');
            }

            return;
        }

        $secret = $providedSecret ?? (is_string($payload['secret_token'] ?? null) ? $payload['secret_token'] : null);

        if (! is_string($secret) || ! hash_equals((string) $expected, $secret)) {
            abort(401, 'Invalid webhook secret.');
        }
    }
}
