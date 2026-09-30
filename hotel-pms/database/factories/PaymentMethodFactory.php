<?php

namespace Database\Factories;

use App\Models\Hotel;
use App\Models\PaymentMethod;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PaymentMethod>
 */
class PaymentMethodFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'hotel_id' => Hotel::factory(),
            'name' => 'Method '.fake()->unique()->numberBetween(1, 99999),
            'type' => 'cash',
            'sort_order' => 0,
            'is_active' => true,
        ];
    }
}
