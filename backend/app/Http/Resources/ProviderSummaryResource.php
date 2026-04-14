<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * @mixin \App\Models\User
 */
class ProviderSummaryResource extends JsonResource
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
            'role' => $this->role->value,
            'profile' => [
                'business_name' => $this->providerProfile?->business_name,
                'bio' => $this->providerProfile?->bio,
                'skills' => $this->providerProfile?->skills ?? [],
                'experience_years' => $this->providerProfile?->experience_years,
                'city' => $this->providerProfile?->city,
                'is_active' => $this->providerProfile?->is_active,
                'profile_image_url' => $this->providerProfile?->profile_image_path
                    ? Storage::disk('public')->url($this->providerProfile->profile_image_path)
                    : null,
            ],
            'average_rating' => $this->reviews_avg_rating !== null ? round((float) $this->reviews_avg_rating, 1) : null,
            'reviews_count' => $this->reviews_count ?? 0,
        ];
    }
}
