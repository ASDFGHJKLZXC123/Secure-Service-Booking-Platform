<?php

namespace App\Http\Controllers\Api;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Booking\ProviderUpdateBookingStatusRequest;
use App\Http\Resources\BookingResource;
use App\Models\Booking;
use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\ValidationException;

class ProviderBookingController extends Controller
{
    public function __construct(private readonly NotificationService $notificationService)
    {
    }

    public function requests(Request $request): AnonymousResourceCollection
    {
        $bookings = Booking::query()
            ->with(['service', 'provider.providerProfile', 'customer', 'payments', 'review'])
            ->where('provider_id', $request->user()->id)
            ->where('status', BookingStatus::Pending)
            ->orderBy('starts_at')
            ->get();

        return BookingResource::collection($bookings);
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $bookings = Booking::query()
            ->with(['service', 'provider.providerProfile', 'customer', 'payments', 'review'])
            ->where('provider_id', $request->user()->id)
            ->orderBy('starts_at')
            ->get();

        return BookingResource::collection($bookings);
    }

    public function show(Request $request, Booking $booking): BookingResource
    {
        abort_unless($booking->provider_id === $request->user()->id, 404);

        $booking->load(['service', 'provider.providerProfile', 'customer', 'payments', 'review']);

        return new BookingResource($booking);
    }

    public function accept(Request $request, Booking $booking): JsonResponse
    {
        return $this->setStatus($request, $booking, BookingStatus::Confirmed);
    }

    public function reject(Request $request, Booking $booking): JsonResponse
    {
        return $this->setStatus($request, $booking, BookingStatus::Rejected);
    }

    public function updateStatus(
        ProviderUpdateBookingStatusRequest $request,
        Booking $booking,
    ): JsonResponse {
        $status = BookingStatus::from($request->validated('status'));

        return $this->setStatus($request, $booking, $status);
    }

    private function setStatus(Request $request, Booking $booking, BookingStatus $status): JsonResponse
    {
        abort_unless($booking->provider_id === $request->user()->id, 404);

        if (
            $status === BookingStatus::Confirmed
            && (float) $booking->total_amount > 0
            && ! $booking->payments()->where('status', PaymentStatus::Succeeded)->exists()
        ) {
            throw ValidationException::withMessages([
                'status' => ['This booking cannot be confirmed until payment succeeds.'],
            ]);
        }

        $terminalStatuses = [BookingStatus::Cancelled, BookingStatus::Rejected];

        if (in_array($booking->status, $terminalStatuses) && ! in_array($status, $terminalStatuses)) {
            throw ValidationException::withMessages([
                'status' => ['Cancelled or rejected bookings cannot be reactivated.'],
            ]);
        }

        $booking->status = $status;

        if (in_array($status, $terminalStatuses)) {
            $booking->cancelled_at = now();
        } else {
            $booking->cancelled_at = null;
            $booking->cancellation_reason = null;
        }

        $booking->save();
        $booking->load(['service', 'provider.providerProfile', 'customer', 'payments']);

        if ($status === BookingStatus::Confirmed) {
            $this->notificationService->sendBookingConfirmed($booking);
        }

        if (in_array($status, $terminalStatuses)) {
            $this->notificationService->sendBookingCancelled($booking);
        }

        if ($status === BookingStatus::Completed) {
            $this->notificationService->sendBookingCompleted($booking);
        }

        return response()->json([
            'message' => 'Booking status updated successfully.',
            'booking' => new BookingResource($booking),
        ]);
    }
}
