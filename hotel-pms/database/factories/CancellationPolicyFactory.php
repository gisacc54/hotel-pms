<?php

namespace Database\Factories;

use App\Models\CancellationPolicy;
use App\Models\Hotel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CancellationPolicy>
 */
class CancellationPolicyFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'hotel_id' => Hotel::factory(),
            'name' => 'Free until '.fake()->unique()->numberBetween(1, 60).' days before',
            'description' => null,
            'free_until_days_before' => 2,
            'fee_type' => 'first_night',
            'fee_percent' => null,
            'fee_amount' => null,
            'sort_order' => 0,
            'is_active' => true,
        ];
    }

    public function nonRefundable(): static
    {
        return $this->state(fn (): array => ['name' => 'Non-refundable '.fake()->unique()->numberBetween(1, 999), 'free_until_days_before' => null, 'fee_type' => 'percent', 'fee_percent' => '100.0000']);
    }
}
