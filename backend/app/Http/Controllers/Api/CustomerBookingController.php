<?php

namespace App\Http\Controllers\Api;

use App\Enums\BookingStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Booking\CancelBookingRequest;
use App\Http\Requests\Booking\CreateBookingRequest;
use App\Http\Requests\Booking\RescheduleBookingRequest;
use App\Http\Resources\BookingResource;
use App\Models\Booking;
use App\Models\Service;
use App\Models\User;
use App\Services\BookingAvailabilityService;
use App\Services\NotificationService;
use App\Services\PaymentService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\ValidationException;

class CustomerBookingController extends Controller
{
    public function __construct(
        private readonly BookingAvailabilityService $availabilityService,
        private readonly PaymentService $paymentService,
        private readonly NotificationService $notificationService,
    ) {
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $bookings = Booking::query()
            ->with(['service', 'provider.providerProfile', 'customer', 'payments', 'review'])
            ->where('customer_id', $request->user()->id)
            ->orderByDesc('starts_at')
            ->get();

        return BookingResource::collection($bookings);
    }

    public function store(CreateBookingRequest $request): JsonResponse
    {
        $service = Service::query()->findOrFail($request->validated('service_id'));
        $provider = User::query()->findOrFail($request->validated('provider_id'));
        $startsAt = Carbon::parse($request->validated('starts_at'));
        $endsAt = $this->availabilityService->validateBookingWindow($service, $provider, $startsAt);
        $pricing = $provider->services()
            ->where('services.id', $service->id)
            ->first();

        $booking = Booking::query()->create([
            'customer_id' => $request->user()->id,
            'provider_id' => $provider->id,
            'service_id' => $service->id,
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'total_amount' => $pricing?->pivot?->custom_price ?? $service->base_price,
            'currency' => config('payment.currency', 'usd'),
            'status' => BookingStatus::Pending,
            'notes' => $request->validated('notes'),
        ]);

        $booking->load(['service', 'provider.providerProfile', 'customer', 'payments', 'review']);
        $this->notificationService->sendNewBookingRequest($booking);

        return response()->json([
            'message' => 'Booking created successfully.',
            'booking' => new BookingResource($booking),
        ], 201);
    }

    public function show(Request $request, Booking $booking): BookingResource
    {
        abort_unless($booking->customer_id === $request->user()->id, 404);

        $booking->load(['service', 'provider.providerProfile', 'customer', 'payments', 'review']);

        return new BookingResource($booking);
    }

    public function cancel(CancelBookingRequest $request, Booking $booking): JsonResponse
    {
        $this->assertCustomerCanChangeBooking($request->user()->id, $booking);

        $booking->update([
            'status' => BookingStatus::Cancelled,
            'cancelled_at' => now(),
            'cancellation_reason' => $request->validated('cancellation_reason'),
        ]);

        $this->paymentService->refundForCancellation(
            $booking->fresh(['payments']),
            $request->validated('cancellation_reason'),
        );
        $this->notificationService->sendBookingCancelled(
            $booking->fresh()->load(['service', 'provider.providerProfile', 'customer'])
        );

        return response()->json([
            'message' => 'Booking cancelled successfully.',
            'booking' => new BookingResource($booking->fresh()->load(['service', 'provider.providerProfile', 'customer', 'payments', 'review'])),
        ]);
    }

    public function reschedule(RescheduleBookingRequest $request, Booking $booking): JsonResponse
    {
        $this->assertCustomerCanChangeBooking($request->user()->id, $booking);

        $startsAt = Carbon::parse($request->validated('starts_at'));
        $service = $booking->service;
        $provider = $booking->provider;
        $endsAt = $this->availabilityService->validateBookingWindow($service, $provider, $startsAt, $booking->id);

        $booking->update([
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'status' => $booking->payments()->where('status', \App\Enums\PaymentStatus::Succeeded)->exists()
                ? BookingStatus::Confirmed
                : BookingStatus::Pending,
            'cancelled_at' => null,
            'cancellation_reason' => null,
        ]);
        $this->notificationService->sendBookingRescheduled(
            $booking->fresh()->load(['service', 'provider.providerProfile', 'customer'])
        );

        return response()->json([
            'message' => 'Booking rescheduled successfully.',
            'booking' => new BookingResource($booking->fresh()->load(['service', 'provider.providerProfile', 'customer', 'payments', 'review'])),
        ]);
    }

    private function assertCustomerCanChangeBooking(int $customerId, Booking $booking): void
    {
        if ($booking->customer_id !== $customerId) {
            abort(404);
        }

        if (! in_array($booking->status, [BookingStatus::Pending, BookingStatus::Confirmed], true)) {
            throw ValidationException::withMessages([
                'booking' => ['Only pending or confirmed bookings can be changed.'],
            ]);
        }

        if ($booking->starts_at->lessThanOrEqualTo(now()->addHours(2))) {
            throw ValidationException::withMessages([
                'booking' => ['Bookings can only be changed at least 2 hours before the appointment.'],
            ]);
        }
    }
}
