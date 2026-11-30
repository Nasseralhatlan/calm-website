<?php

declare(strict_types=1);

namespace App\Services\Occasion;

use App\Enums\OccasionPaymentStatus;
use App\Enums\OccasionRequestStatus;
use App\Models\OccasionRequest;
use App\Models\User;
use App\Services\Notification\OwnerNotifier;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Occasion leads: capture one, list a guest's own, and let the events team work
 * the queue. Creating a lead also alerts the team and opens the deposit
 * payment (see OccasionDepositService).
 */
final class OccasionRequestService
{
    public function __construct(
        private readonly OwnerNotifier $owner,
        private readonly OccasionDepositService $deposits,
    ) {}

    /**
     * Record a lead, alert the events team, and open the deposit payment.
     * The lead is saved first: if Moyasar fails it's kept (awaiting_deposit,
     * no payment_url) and the guest can retry with pay-deposit.
     *
     * @param  array<string, mixed>  $details  everything the wizard collected beyond the type
     * @param  array{color_theme?: ?string, event_date?: ?string, items?: ?list<string>, estimate_min_sar?: ?int, estimate_max_sar?: ?int}  $plan  the planning-flow columns
     * @param  (\Closure(OccasionRequest): array{success: string, back: string})|null  $returnUrls  Where Moyasar sends the payer
     *                                                                                              (the web passes its own pages; null = the app's).
     */
    public function create(User $user, string $occasionType, array $details, array $plan = [], ?\Closure $returnUrls = null): OccasionRequest
    {
        $request = OccasionRequest::create([
            ...$plan,
            'user_id' => $user->id,
            'occasion_type' => $occasionType,
            'details' => $details,
            'status' => OccasionRequestStatus::New,
            'payment_status' => OccasionPaymentStatus::AwaitingDeposit,
            'deposit_amount' => $this->deposits->configuredDepositMinor(),
        ]);

        // Fire-and-forget: OwnerNotifier swallows its own failures, so a mail
        // hiccup never costs us the lead.
        $this->owner->occasionRequested($request->fresh('user') ?? $request);

        return $this->deposits->start($request, $returnUrls ? $returnUrls($request) : null);
    }

    /** The guest's own requests, newest first — "follow your request". */
    public function forUserPaginated(User $user): LengthAwarePaginator
    {
        return OccasionRequest::query()
            ->where('user_id', $user->id)
            ->latest()
            ->paginate(config('pagination.per_page'))
            ->withQueryString();
    }

    /**
     * The events team's queue, newest first. `$status` filters to one pipeline
     * stage, `$paymentStatus` to one payment stage; `$search` matches the
     * guest's name or phone.
     */
    public function forAdminPaginated(?string $status = null, ?string $search = null, ?string $paymentStatus = null): LengthAwarePaginator
    {
        return OccasionRequest::query()
            ->with('user:id,name,phone')
            ->when($status !== null, fn ($q) => $q->where('status', $status))
            ->when($paymentStatus !== null, fn ($q) => $q->where('payment_status', $paymentStatus))
            ->when($search !== null, fn ($q) => $q->whereHas(
                'user',
                fn ($u) => $u->where('name', 'like', "%{$search}%")->orWhere('phone', 'like', "%{$search}%"),
            ))
            ->latest()
            ->paginate(config('pagination.per_page'))
            ->withQueryString();
    }

    /** Move a lead along the pipeline. */
    public function updateStatus(OccasionRequest $request, OccasionRequestStatus $status): OccasionRequest
    {
        $request->update(['status' => $status]);

        return $request;
    }
}
