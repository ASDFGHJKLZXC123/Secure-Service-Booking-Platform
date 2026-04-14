<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\Booking
 */
class AdminBookingReportResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status->value,
            'starts_at' => $this->starts_at?->toIso8601String(),
            'ends_at' => $this->ends_at?->toIso8601String(),
            'total_amount' => (float) $this->total_amount,
            'currency' => $this->currency,
            'customer_name' => $this->customer?->name,
            'provider_name' => $this->provider?->providerProfile?->business_name ?? $this->provider?->name,
            'service_name' => $this->service?->name,
            'payment_status' => $this->payments->sortByDesc('created_at')->first()?->status?->value,
            'review_rating' => $this->review?->rating,
        ];
    }
}
