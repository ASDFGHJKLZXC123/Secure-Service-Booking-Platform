<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\Service
 */
class ServiceResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'description' => $this->description,
            'base_price' => (float) $this->base_price,
            'duration_minutes' => $this->duration_minutes,
            'is_active' => $this->is_active,
            'average_rating' => $this->reviews_avg_rating !== null ? round((float) $this->reviews_avg_rating, 1) : null,
            'reviews_count' => $this->reviews_count ?? 0,
            'category' => new ServiceCategoryResource($this->whenLoaded('category')),
            'providers' => ProviderSummaryResource::collection($this->whenLoaded('providers')),
            'reviews' => $this->whenLoaded('reviews', fn () => ReviewResource::collection(
                $this->reviews->sortByDesc('created_at')->values()
            )),
        ];
    }
}
