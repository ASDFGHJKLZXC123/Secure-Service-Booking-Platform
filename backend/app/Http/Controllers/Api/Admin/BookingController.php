<?php

namespace App\Http\Controllers\Api\Admin;

use App\Enums\BookingStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\BookingResource;
use App\Models\Booking;
use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class BookingController extends Controller
{
    public function __construct(private readonly NotificationService $notificationService)
    {
    }

    public function update(Request $request, Booking $booking): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::enum(BookingStatus::class)],
        ]);

        $previousStatus = $booking->status;
        $newStatus = BookingStatus::from($validated['status']);

        $terminalStatuses = [BookingStatus::Cancelled, BookingStatus::Rejected];

        $booking->status = $newStatus;

        if (in_array($newStatus, $terminalStatuses)) {
            $booking->cancelled_at = now();
        } else {
            $booking->cancelled_at = null;
            $booking->cancellation_reason = null;
        }

        $booking->save();
        $booking->load(['service', 'provider.providerProfile', 'customer', 'payments', 'review']);

        if ($newStatus === BookingStatus::Confirmed && $previousStatus !== BookingStatus::Confirmed) {
            $this->notificationService->sendBookingConfirmed($booking);
        }

        if (in_array($newStatus, $terminalStatuses) && ! in_array($previousStatus, $terminalStatuses)) {
            $this->notificationService->sendBookingCancelled($booking);
        }

        if ($newStatus === BookingStatus::Completed && $previousStatus !== BookingStatus::Completed) {
            $this->notificationService->sendBookingCompleted($booking);
        }

        return response()->json([
            'message' => 'Booking status updated successfully.',
            'booking' => new BookingResource($booking),
        ]);
    }
}
