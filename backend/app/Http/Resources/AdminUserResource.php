<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\User
 */
class AdminUserResource extends JsonResource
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
            'role' => $this->role->value,
            'account_status' => $this->account_status->value,
            'email_verified_at' => $this->email_verified_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'customer_bookings_count' => $this->customer_bookings_count ?? 0,
            'provider_bookings_count' => $this->provider_bookings_count ?? 0,
            'provider_profile' => [
                'business_name' => $this->providerProfile?->business_name,
                'city' => $this->providerProfile?->city,
                'is_active' => $this->providerProfile?->is_active,
            ],
        ];
    }
}
