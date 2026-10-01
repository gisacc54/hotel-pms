<?php

namespace Database\Factories;

use App\Models\Guest;
use App\Models\Hotel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Guest>
 */
class GuestFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'hotel_id' => Hotel::factory(),
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName(),
            'email' => fake()->unique()->safeEmail(),
            'phone' => '+255 7'.fake()->unique()->numerify('## ### ###'),
            'nationality' => 'TZ',
            'country_code' => 'TZ',
            'address' => null,
            'city' => null,
            'date_of_birth' => null,
            'source' => 'direct',
            'merged_into_guest_id' => null,
            'merged_at' => null,
        ];
    }
}
