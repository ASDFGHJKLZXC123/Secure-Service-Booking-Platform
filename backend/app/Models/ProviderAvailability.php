<?php

namespace App\Models;

use Database\Factories\ProviderAvailabilityFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['provider_id', 'day_of_week', 'start_time', 'end_time', 'is_active'])]
class ProviderAvailability extends Model
{
    /** @use HasFactory<ProviderAvailabilityFactory> */
    use HasFactory;

    public function provider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'provider_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }
}
