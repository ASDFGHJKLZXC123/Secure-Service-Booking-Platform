<?php

namespace App\Http\Controllers\Api;

use App\Enums\BookingStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\BookingResource;
use App\Http\Resources\ProviderBlockedWindowResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProviderDashboardController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $provider = $request->user();

        $bookings = $provider->providerBookings()
            ->with(['service', 'customer', 'provider.providerProfile'])
            ->orderBy('starts_at')
            ->get();

        $pendingRequests = $bookings->where('status', BookingStatus::Pending);
        $confirmedBookings = $bookings->where('status', BookingStatus::Confirmed);
        $completedBookings = $bookings->where('status', BookingStatus::Completed);
        $upcomingBookings = $bookings
            ->whereIn('status', [BookingStatus::Pending, BookingStatus::Confirmed])
            ->where('starts_at', '>=', now())
            ->take(5)
            ->values();

        return response()->json([
            'summary' => [
                'pending_requests' => $pendingRequests->count(),
                'confirmed_bookings' => $confirmedBookings->count(),
                'completed_bookings' => $completedBookings->count(),
                'upcoming_bookings' => $upcomingBookings->count(),
            ],
            'incoming_requests' => BookingResource::collection($pendingRequests->values()),
            'upcoming_bookings' => BookingResource::collection($upcomingBookings),
            'blocked_windows' => ProviderBlockedWindowResource::collection(
                $provider->blockedWindows()->orderBy('starts_at')->get()
            ),
        ]);
    }
}
