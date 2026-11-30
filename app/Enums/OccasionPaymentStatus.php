<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Where an occasion request's money stands. Separate from the team's pipeline
 * (OccasionRequestStatus): a lead can be "ongoing" while still awaiting its
 * deposit, and the team moves the pipeline by hand.
 *
 * awaiting_deposit → deposit_paid → fully_paid
 *                                 ↘ refunded (only before fully paid)
 */
enum OccasionPaymentStatus: string
{
    /** Request saved; the guest hasn't paid the deposit yet. Kept as a lead. */
    case AwaitingDeposit = 'awaiting_deposit';

    /** Moyasar confirmed the deposit. */
    case DepositPaid = 'deposit_paid';

    /** The rest was paid outside the app; an admin recorded it. */
    case FullyPaid = 'fully_paid';

    /** An admin refunded the deposit through Moyasar. */
    case Refunded = 'refunded';

    public function label(bool $ar): string
    {
        return match ($this) {
            self::AwaitingDeposit => $ar ? 'بانتظار العربون' : 'Awaiting deposit',
            self::DepositPaid => $ar ? 'تم دفع العربون' : 'Deposit paid',
            self::FullyPaid => $ar ? 'مدفوع بالكامل' : 'Fully paid',
            self::Refunded => $ar ? 'تم استرداد العربون' : 'Deposit refunded',
        };
    }

    public function pill(): string
    {
        return match ($this) {
            self::AwaitingDeposit => '#f59e0b',
            self::DepositPaid => '#3b82f6',
            self::FullyPaid => '#16a34a',
            self::Refunded => '#6b7280',
        };
    }
}
