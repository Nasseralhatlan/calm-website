<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\Api\OccasionRequestOwnerRequest;
use App\Http\Requests\Api\StoreOccasionRequest;
use App\Http\Resources\Api\OccasionRequestResource;
use App\Models\OccasionRequest;
use App\Services\Occasion\OccasionDepositService;
use App\Services\Occasion\OccasionRequestService;
use Illuminate\Http\JsonResponse;
use Illuminate\View\View;

/**
 * The occasions flow on the web — a 1:1 twin of the app's: pick an occasion,
 * theme → place → guests → date, the build sequence, the suggested pieces,
 * then the refundable deposit on Moyasar's hosted page. The page is public;
 * only sending the request needs an account.
 *
 * Same services as the API. The only web-specific part is where Moyasar sends
 * the payer back: our status page instead of the app's WebView markers.
 */
class OccasionsController extends Controller
{
    public function __construct(
        private readonly OccasionRequestService $requests,
        private readonly OccasionDepositService $deposits,
    ) {}

    public function show(): View
    {
        return view('occasions.show', [
            'depositSar' => intdiv($this->deposits->configuredDepositMinor(), 100),
        ]);
    }

    /** Save the request and open its first payment page. */
    public function store(StoreOccasionRequest $request): JsonResponse
    {
        $occasionRequest = $this->requests->create(
            $request->user(),
            $request->validated('occasion_type'),
            $request->details(),
            $request->plan(),
            $this->returnUrls(...),
        );

        return $this->paymentResponse($request, $occasionRequest);
    }

    /** A fresh payment page for an unpaid request (left Moyasar, or later from My trips). */
    public function pay(OccasionRequestOwnerRequest $request, OccasionRequest $occasionRequest): JsonResponse
    {
        $occasionRequest = $this->deposits->restart($occasionRequest, $this->returnUrls($occasionRequest));

        return $this->paymentResponse($request, $occasionRequest);
    }

    /**
     * Moyasar returns the payer here — after paying, or with ?back=1 when they
     * left the hosted page. Re-checks with Moyasar first, so a payment made
     * just before backing out still shows as paid.
     */
    public function status(OccasionRequestOwnerRequest $request, OccasionRequest $occasionRequest): View
    {
        $occasionRequest = $this->deposits->checkPaymentStatus($occasionRequest);

        return view('occasions.status', [
            'occasionRequest' => $occasionRequest,
            // Left Moyasar's page, or came back from a declined attempt
            // (Moyasar appends ?status=failed).
            'notCompleted' => $request->boolean('back') || $request->query('status') === 'failed',
        ]);
    }

    /** @return array{success: string, back: string} */
    private function returnUrls(OccasionRequest $occasionRequest): array
    {
        return [
            'success' => route('occasions.status', $occasionRequest),
            'back' => route('occasions.status', ['occasionRequest' => $occasionRequest, 'back' => 1]),
        ];
    }

    private function paymentResponse(StoreOccasionRequest|OccasionRequestOwnerRequest $request, OccasionRequest $occasionRequest): JsonResponse
    {
        return response()->json([
            'request' => OccasionRequestResource::make($occasionRequest)->resolve($request),
            // Null when Moyasar was unreachable (the request is still saved) or
            // the deposit turned out to be paid already.
            'payment_url' => $occasionRequest->isAwaitingDeposit() ? $occasionRequest->payment_url : null,
            'status_url' => route('occasions.status', $occasionRequest),
        ]);
    }
}
