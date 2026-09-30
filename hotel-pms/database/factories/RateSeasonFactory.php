<?php

namespace Database\Factories;

use App\Models\Hotel;
use App\Models\RateSeason;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RateSeason>
 */
class RateSeasonFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'hotel_id' => Hotel::factory(),
            'name' => 'Season '.fake()->unique()->numberBetween(1, 99999),
            'first_night' => '2026-12-20',
            'last_night' => '2027-01-05',
            'is_active' => true,
        ];
    }
}
