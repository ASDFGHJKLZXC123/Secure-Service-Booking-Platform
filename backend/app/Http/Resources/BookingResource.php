<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\Booking
 */
class BookingResource extends JsonResource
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
            'notes' => $this->notes,
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'cancellation_reason' => $this->cancellation_reason,
            'service' => [
                'id' => $this->service?->id,
                'name' => $this->service?->name,
                'slug' => $this->service?->slug,
                'duration_minutes' => $this->service?->duration_minutes,
            ],
            'customer' => [
                'id' => $this->customer?->id,
                'name' => $this->customer?->name,
                'email' => $this->customer?->email,
            ],
            'provider' => [
                'id' => $this->provider?->id,
                'name' => $this->provider?->name,
                'email' => $this->provider?->email,
                'business_name' => $this->provider?->providerProfile?->business_name,
            ],
            'latest_payment' => $this->whenLoaded('payments', function (): ?array {
                $payment = $this->payments->sortByDesc('created_at')->first();

                if (! $payment) {
                    return null;
                }

                return [
                    'id' => $payment->id,
                    'status' => $payment->status->value,
                    'amount' => (float) $payment->amount,
                    'currency' => $payment->currency,
                ];
            }),
            'review' => $this->whenLoaded('review', function (): ?array {
                if (! $this->review) {
                    return null;
                }

                return [
                    'id' => $this->review->id,
                    'rating' => $this->review->rating,
                    'comment' => $this->review->comment,
                    'created_at' => $this->review->created_at?->toIso8601String(),
                ];
            }),
        ];
    }
}
