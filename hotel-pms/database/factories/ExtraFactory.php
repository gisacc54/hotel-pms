<?php

namespace Database\Factories;

use App\Models\Extra;
use App\Models\Hotel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Extra>
 */
class ExtraFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'hotel_id' => Hotel::factory(),
            'name' => 'Extra '.fake()->unique()->numberBetween(1, 99999),
            'description' => null,
            'price' => '15000.00',
            'pricing_mode' => 'per_person_night',
            'sort_order' => 0,
            'is_active' => true,
        ];
    }
}
