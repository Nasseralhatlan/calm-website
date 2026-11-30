<?php

declare(strict_types=1);

namespace App\Http\Resources\Api;

use App\Enums\OccasionPaymentStatus;
use App\Models\OccasionRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One occasion lead as the guest sees it. `details` is echoed back verbatim so
 * the app can render whatever the wizard asked at the time — old rows keep
 * rendering after the catalogue changes.
 *
 * Money here is in SAR (the occasions deposit contract), unlike bookings,
 * which return halalas. `payment_url` is only present while the deposit is
 * still awaited and a payment page is open.
 *
 * @mixin OccasionRequest
 */
class OccasionRequestResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $ar = app()->getLocale() !== 'en';
        $awaiting = $this->payment_status === OccasionPaymentStatus::AwaitingDeposit;

        return [
            'id' => $this->id,
            'occasion_type' => $this->occasion_type,
            'details' => $this->details ?? [],
            'status' => $this->status?->value,
            // An unpaid request isn't processed (paid service), so it doesn't
            // read as "New" to the guest — it reads as awaiting its deposit.
            'status_label' => $awaiting ? $this->payment_status->label($ar) : $this->status?->label($ar),
            'color_theme' => $this->color_theme,
            'event_date' => $this->event_date?->toDateString(),
            'items' => $this->items ?? [],
            'estimate_min' => $this->estimate_min_sar,
            'estimate_max' => $this->estimate_max_sar,
            // Null on requests made before deposits existed.
            'payment_status' => $this->payment_status?->value,
            'payment_status_label' => $this->payment_status?->label($ar),
            'deposit_amount' => self::sar($this->deposit_amount),
            'deposit_paid_at' => $this->deposit_paid_at?->toIso8601String(),
            'fully_paid_at' => $this->fully_paid_at?->toIso8601String(),
            'refunded_at' => $this->refunded_at?->toIso8601String(),
            'final_price' => self::sar($this->final_price),
            'payment_url' => $awaiting ? $this->payment_url : null,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }

    /** Halalas → SAR, a whole number when there are no halalas (400, not 400.0). */
    private static function sar(?int $minor): int|float|null
    {
        if ($minor === null) {
            return null;
        }

        return $minor % 100 === 0 ? intdiv($minor, 100) : round($minor / 100, 2);
    }
}
