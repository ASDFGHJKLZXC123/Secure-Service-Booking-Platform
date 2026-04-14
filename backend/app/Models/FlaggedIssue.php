<?php

namespace App\Models;

use Database\Factories\FlaggedIssueFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

#[Fillable([
    'reporter_id',
    'issueable_type',
    'issueable_id',
    'category',
    'description',
    'status',
    'resolved_at',
])]
class FlaggedIssue extends Model
{
    /** @use HasFactory<FlaggedIssueFactory> */
    use HasFactory;

    public function reporter(): MorphTo
    {
        return $this->morphTo();
    }

    public function issueable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'resolved_at' => 'datetime',
        ];
    }
}
