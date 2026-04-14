<?php

namespace Database\Factories;

use App\Models\Booking;
use App\Models\FlaggedIssue;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FlaggedIssue>
 */
class FlaggedIssueFactory extends Factory
{
    protected $model = FlaggedIssue::class;

    public function definition(): array
    {
        return [
            'reporter_id' => User::factory(),
            'issueable_type' => Booking::class,
            'issueable_id' => Booking::factory(),
            'category' => 'booking',
            'description' => fake()->sentence(),
            'status' => 'open',
            'resolved_at' => null,
        ];
    }
}
