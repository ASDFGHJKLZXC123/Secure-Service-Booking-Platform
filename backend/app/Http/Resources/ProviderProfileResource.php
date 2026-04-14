<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * @mixin \App\Models\User
 */
class ProviderProfileResource extends JsonResource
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
            'services' => $this->services->map(static function ($service): array {
                return [
                    'id' => $service->id,
                    'name' => $service->name,
                    'slug' => $service->slug,
                    'description' => $service->description,
                    'base_price' => (float) $service->base_price,
                    'custom_price' => (float) $service->pivot->custom_price,
                    'duration_minutes' => $service->duration_minutes,
                    'is_active' => (bool) $service->pivot->is_active,
                    'category' => [
                        'id' => $service->category?->id,
                        'name' => $service->category?->name,
                        'slug' => $service->category?->slug,
                    ],
                ];
            })->all(),
            'availability' => ProviderAvailabilityResource::collection($this->availability),
            'blocked_windows' => ProviderBlockedWindowResource::collection($this->blockedWindows),
            'reviews' => $this->whenLoaded('providerReviews', fn () => ReviewResource::collection(
                $this->providerReviews->sortByDesc('created_at')->values()
            )),
        ];
    }
}
