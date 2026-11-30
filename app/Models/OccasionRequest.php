<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\OccasionPaymentStatus;
use App\Enums\OccasionRequestStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One occasion planning lead. `details` holds whatever the wizard collected
 * beyond the occasion type — see the migration for why it's a blob. The
 * planning flow's theme/date/items and the deposit live in real columns.
 *
 * Money: deposit_amount and final_price are halalas; estimate_*_sar are the
 * whole-SAR range the app showed (reference only).
 */
class OccasionRequest extends Model
{
    use HasUuids;

    protected $fillable = [
        'user_id',
        'occasion_type',
        'details',
        'status',
        'color_theme',
        'event_date',
        'items',
        'estimate_min_sar',
        'estimate_max_sar',
        'payment_status',
        'deposit_amount',
        'payment_id',
        'payment_url',
        'payment_method',
        'payment_response',
        'deposit_paid_at',
        'final_price',
        'fully_paid_at',
        'refunded_at',
    ];

    protected function casts(): array
    {
        return [
            'details' => 'array',
            'status' => OccasionRequestStatus::class,
            'event_date' => 'date',
            'items' => 'array',
            'estimate_min_sar' => 'integer',
            'estimate_max_sar' => 'integer',
            'payment_status' => OccasionPaymentStatus::class,
            'deposit_amount' => 'integer',
            'payment_response' => 'array',
            'deposit_paid_at' => 'datetime',
            'final_price' => 'integer',
            'fully_paid_at' => 'datetime',
            'refunded_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** One field out of `details`, or null when the wizard didn't collect it. */
    public function detail(string $key): mixed
    {
        return $this->details[$key] ?? null;
    }

    /**
     * Requests the events team works on: the deposit is paid (or settled
     * past it), or it predates deposits. Occasions are a paid service, so an
     * unpaid request isn't processed at all.
     *
     * @param  Builder<OccasionRequest>  $query
     */
    public function scopeProcessable(Builder $query): void
    {
        $query->where(fn (Builder $q) => $q
            ->whereNull('payment_status')
            ->orWhere('payment_status', '!=', OccasionPaymentStatus::AwaitingDeposit->value));
    }

    public function isAwaitingDeposit(): bool
    {
        return $this->payment_status === OccasionPaymentStatus::AwaitingDeposit;
    }
}
