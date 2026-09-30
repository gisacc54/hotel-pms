<?php

namespace Database\Factories;

use App\Models\Hotel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Hotel>
 */
class HotelFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->company().' Hotel',
            'email' => fake()->unique()->companyEmail(),
            'phone' => '+255 700 000 000',
            'address' => fake()->streetAddress(),
            'city' => 'Dar es Salaam',
            'country_code' => 'TZ',
            'timezone' => 'Africa/Dar_es_Salaam',
            'currency' => 'TZS',
            'locale' => 'en-GB',
            'check_in_time' => '14:00',
            'check_out_time' => '11:00',
            'session_timeout_minutes' => 30,
            'weekend_nights' => [5, 6],
        ];
    }
}
