<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\Payment
 */
class PaymentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'booking_id' => $this->booking_id,
            'gateway' => $this->gateway,
            'gateway_reference' => $this->gateway_reference,
            'amount' => (float) $this->amount,
            'currency' => $this->currency,
            'status' => $this->status->value,
            'failure_reason' => $this->failure_reason,
            'refund_reason' => $this->refund_reason,
            'paid_at' => $this->paid_at?->toIso8601String(),
            'refunded_at' => $this->refunded_at?->toIso8601String(),
            'booking' => [
                'id' => $this->booking?->id,
                'status' => $this->booking?->status?->value,
                'service_name' => $this->booking?->service?->name,
            ],
        ];
    }
}
