<?php

namespace App\Http\Controllers\Api\Admin;

use App\Enums\BookingStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\FlaggedIssue;
use App\Models\Payment;
use App\Models\Service;
use App\Models\User;
use Illuminate\Http\JsonResponse;

class DashboardController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return response()->json([
            'summary' => [
                'total_users' => User::query()->count(),
                'customers' => User::query()->where('role', UserRole::Customer)->count(),
                'providers' => User::query()->where('role', UserRole::Provider)->count(),
                'admins' => User::query()->where('role', UserRole::Admin)->count(),
                'active_services' => Service::query()->where('is_active', true)->count(),
                'bookings_total' => Booking::query()->count(),
                'bookings_pending' => Booking::query()->where('status', BookingStatus::Pending)->count(),
                'bookings_confirmed' => Booking::query()->where('status', BookingStatus::Confirmed)->count(),
                'bookings_completed' => Booking::query()->where('status', BookingStatus::Completed)->count(),
                'payments_total' => (float) Payment::query()->sum('amount'),
                'payments_count' => Payment::query()->count(),
                'open_issues' => FlaggedIssue::query()->where('status', 'open')->count(),
            ],
        ]);
    }
}
