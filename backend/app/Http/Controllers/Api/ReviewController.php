<?php

namespace App\Http\Controllers\Api;

use App\Enums\BookingStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Review\StoreReviewRequest;
use App\Http\Resources\ReviewResource;
use App\Models\Booking;
use App\Models\Review;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\ValidationException;

class ReviewController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $reviews = Review::query()
            ->with(['customer', 'service', 'provider.providerProfile', 'booking'])
            ->where('customer_id', $request->user()->id)
            ->latest()
            ->get();

        return ReviewResource::collection($reviews);
    }

    public function store(StoreReviewRequest $request): JsonResponse
    {
        $booking = Booking::query()
            ->with(['review', 'service', 'provider.providerProfile', 'customer'])
            ->findOrFail($request->validated('booking_id'));

        if ($booking->customer_id !== $request->user()->id) {
            abort(404);
        }

        if ($booking->status !== BookingStatus::Completed) {
            throw ValidationException::withMessages([
                'booking_id' => ['Reviews can only be left for completed bookings.'],
            ]);
        }

        if ($booking->review) {
            throw ValidationException::withMessages([
                'booking_id' => ['A review has already been submitted for this booking.'],
            ]);
        }

        $review = Review::query()->create([
            'booking_id' => $booking->id,
            'customer_id' => $booking->customer_id,
            'provider_id' => $booking->provider_id,
            'service_id' => $booking->service_id,
            'rating' => $request->validated('rating'),
            'comment' => $request->validated('comment'),
        ]);

        $review->load(['customer', 'service', 'provider.providerProfile', 'booking']);

        return response()->json([
            'message' => 'Review submitted successfully.',
            'review' => new ReviewResource($review),
        ], 201);
    }
}
