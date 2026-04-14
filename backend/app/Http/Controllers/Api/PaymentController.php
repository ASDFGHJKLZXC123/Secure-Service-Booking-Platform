<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Payment\AttemptPaymentRequest;
use App\Http\Resources\BookingResource;
use App\Http\Resources\PaymentResource;
use App\Models\Booking;
use App\Models\Payment;
use App\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class PaymentController extends Controller
{
    public function __construct(private readonly PaymentService $paymentService)
    {
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $payments = Payment::query()
            ->with(['booking.service'])
            ->where('customer_id', $request->user()->id)
            ->latest()
            ->get();

        return PaymentResource::collection($payments);
    }

    public function show(Request $request, Payment $payment): PaymentResource
    {
        abort_unless($payment->customer_id === $request->user()->id, 404);

        $payment->load(['booking.service']);

        return new PaymentResource($payment);
    }

    public function attempt(
        AttemptPaymentRequest $request,
        Booking $booking,
    ): JsonResponse {
        abort_unless($booking->customer_id === $request->user()->id, 404);

        $payment = $this->paymentService->attemptPayment(
            $booking->loadMissing('service'),
            $request->validated('payment_method_token'),
            $request->user(),
        );

        $payment->load(['booking.service']);

        return response()->json([
            'message' => 'Payment processed.',
            'payment' => new PaymentResource($payment),
            'booking' => new BookingResource($booking->fresh()->load(['service', 'provider.providerProfile', 'customer', 'payments', 'review'])),
        ], $payment->status->value === 'succeeded' ? 201 : 200);
    }
}
