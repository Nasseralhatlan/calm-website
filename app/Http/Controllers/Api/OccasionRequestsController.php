<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\OccasionRequestOwnerRequest;
use App\Http\Requests\Api\StoreOccasionRequest;
use App\Http\Resources\Api\OccasionRequestResource;
use App\Http\Responses\ApiResponse;
use App\Models\OccasionRequest;
use App\Models\User;
use App\Services\Occasion\OccasionDepositService;
use App\Services\Occasion\OccasionRequestService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OccasionRequestsController extends Controller
{
    public function __construct(
        private readonly OccasionRequestService $service,
        private readonly OccasionDepositService $deposits,
    ) {}

    /** The guest's own occasion requests, newest first — read-only tracking. */
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $paginator = $this->service->forUserPaginated($user);

        return ApiResponse::success(
            data: [
                'items' => OccasionRequestResource::collection($paginator->items())->resolve($request),
                'pagination' => [
                    'page' => $paginator->currentPage(),
                    'per_page' => $paginator->perPage(),
                    'total' => $paginator->total(),
                    'last_page' => $paginator->lastPage(),
                    'has_more' => $paginator->hasMorePages(),
                ],
            ],
            message: 'Occasion requests fetched.',
        );
    }

    /**
     * Record an occasion planning lead, alert the events team, and open the
     * deposit payment. The response carries `payment_url` for the app's
     * WebView; it's null if Moyasar was unreachable (the lead is still saved —
     * the app retries with pay-deposit).
     */
    public function store(StoreOccasionRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $occasionRequest = $this->service->create(
            $user,
            $request->validated('occasion_type'),
            $request->details(),
            $request->plan(),
        );

        return ApiResponse::success(
            data: OccasionRequestResource::make($occasionRequest)->resolve($request),
            message: 'Occasion request received — our events team will be in touch with ideas.',
            status: 201,
        );
    }

    /**
     * Check the deposit with Moyasar (the source of truth) and return the
     * request. The app polls this every 2s for up to 20s after payment.
     */
    public function paymentStatus(OccasionRequestOwnerRequest $request, OccasionRequest $occasionRequest): JsonResponse
    {
        $occasionRequest = $this->deposits->checkPaymentStatus($occasionRequest);

        return ApiResponse::success(
            data: OccasionRequestResource::make($occasionRequest)->resolve($request),
            message: 'Payment status checked.',
        );
    }

    /**
     * A fresh payment page for a guest who left the first one, from My
     * orders. Only while the deposit is awaited; never charges twice.
     */
    public function payDeposit(OccasionRequestOwnerRequest $request, OccasionRequest $occasionRequest): JsonResponse
    {
        $occasionRequest = $this->deposits->restart($occasionRequest);

        return ApiResponse::success(
            data: OccasionRequestResource::make($occasionRequest)->resolve($request),
            message: $occasionRequest->isAwaitingDeposit()
                ? 'Payment page ready.'
                : 'The deposit was already paid.',
        );
    }
}
