<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\AdminBookingReportResource;
use App\Http\Resources\AdminPaymentReportResource;
use App\Models\Booking;
use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ReportController extends Controller
{
    public function bookings(Request $request): AnonymousResourceCollection
    {
        $query = Booking::query()
            ->with(['service', 'provider.providerProfile', 'customer', 'payments', 'review']);

        if ($status = $request->string('status')->toString()) {
            $query->where('status', $status);
        }

        if ($dateFrom = $request->string('date_from')->toString()) {
            $query->whereDate('starts_at', '>=', $dateFrom);
        }

        if ($dateTo = $request->string('date_to')->toString()) {
            $query->whereDate('starts_at', '<=', $dateTo);
        }

        if ($customerId = $request->integer('customer_id')) {
            $query->where('customer_id', $customerId);
        }

        if ($providerId = $request->integer('provider_id')) {
            $query->where('provider_id', $providerId);
        }

        if ($serviceId = $request->integer('service_id')) {
            $query->where('service_id', $serviceId);
        }

        return AdminBookingReportResource::collection($query->latest('starts_at')->get());
    }

    public function payments(Request $request): AnonymousResourceCollection
    {
        $query = Payment::query()
            ->with(['booking.service', 'booking.provider.providerProfile', 'customer']);

        if ($status = $request->string('status')->toString()) {
            $query->where('status', $status);
        }

        return AdminPaymentReportResource::collection($query->latest()->get());
    }
}
