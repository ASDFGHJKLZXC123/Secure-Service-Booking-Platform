<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

// Imported here to include recent_bookings in profile responses
use App\Http\Resources\BookingResource;

/**
 * @mixin \App\Models\User
 */
class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'avatar_url' => $this->avatar_path
                ? Storage::disk('public')->url($this->avatar_path)
                : null,
            'preferred_contact_method' => $this->preferred_contact_method?->value,
            'role' => $this->role->value,
            'account_status' => $this->account_status->value,
            'payment_gateway_customer_id' => $this->payment_gateway_customer_id,
            'email_verified_at' => $this->email_verified_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'bookings_count' => $this->when(
                $this->customer_bookings_count !== null,
                fn () => (int) $this->customer_bookings_count,
            ),
            'recent_bookings' => $this->whenLoaded(
                'customerBookings',
                fn () => BookingResource::collection($this->customerBookings),
            ),
        ];
    }
}
