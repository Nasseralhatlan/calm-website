<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\OccasionRequestStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\MarkOccasionFullyPaidRequest;
use App\Http\Requests\Admin\RefundOccasionDepositRequest;
use App\Http\Requests\Admin\UpdateOccasionRequestStatusRequest;
use App\Models\OccasionRequest;
use App\Services\Occasion\OccasionDepositService;
use App\Services\Occasion\OccasionRequestService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OccasionRequestsController extends Controller
{
    public function __construct(
        private readonly OccasionRequestService $service,
        private readonly OccasionDepositService $deposits,
    ) {}

    /** The events team's queue — every lead, filterable by pipeline stage. */
    public function index(Request $request): View
    {
        $status = $request->string('status')->toString() ?: null;
        $search = $request->string('q')->toString() ?: null;
        $payment = $request->string('payment')->toString() ?: null;

        return view('admin.occasion-requests.index', [
            'requests' => $this->service->forAdminPaginated($status, $search, $payment),
            'status' => $status,
            'search' => $search,
            'payment' => $payment,
        ]);
    }

    public function updateStatus(UpdateOccasionRequestStatusRequest $request, OccasionRequest $occasionRequest): RedirectResponse
    {
        $this->service->updateStatus(
            $occasionRequest,
            OccasionRequestStatus::from($request->validated('status')),
        );

        return redirect()
            ->back()
            ->with('status', __('Occasion request updated.'));
    }

    /** The rest was paid outside the app — close out the money side. */
    public function markFullyPaid(MarkOccasionFullyPaidRequest $request, OccasionRequest $occasionRequest): RedirectResponse
    {
        $this->deposits->markFullyPaid($occasionRequest, $request->finalPriceMinor());

        return redirect()
            ->back()
            ->with('status', __('Occasion request marked as fully paid.'));
    }

    /** Give the deposit back through Moyasar (only before it's fully paid). */
    public function refundDeposit(RefundOccasionDepositRequest $request, OccasionRequest $occasionRequest): RedirectResponse
    {
        $this->deposits->refund($occasionRequest);

        return redirect()
            ->back()
            ->with('status', __('Deposit refunded through Moyasar.'));
    }
}
