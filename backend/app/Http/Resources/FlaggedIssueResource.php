<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin \App\Models\FlaggedIssue
 */
class FlaggedIssueResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'category' => $this->category,
            'description' => $this->description,
            'status' => $this->status,
            'resolved_at' => $this->resolved_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'reporter' => [
                'id' => $this->reporter?->id,
                'name' => $this->reporter?->name,
            ],
            'issueable' => [
                'type' => class_basename($this->issueable_type),
                'id' => $this->issueable_id,
            ],
        ];
    }
}
