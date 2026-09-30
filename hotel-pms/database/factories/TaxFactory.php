<?php

namespace Database\Factories;

use App\Models\Hotel;
use App\Models\Tax;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Tax>
 */
class TaxFactory extends Factory
{
    /**
     * An 18 % tax included in the price (like VAT) unless a state says otherwise.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'hotel_id' => Hotel::factory(),
            'name' => 'Tax '.fake()->unique()->numberBetween(1, 99999),
            'calculation' => 'percent',
            'rate' => '18.0000',
            'amount' => null,
            'basis' => null,
            'is_inclusive' => true,
            'applies_to_rooms' => true,
            'applies_to_extras' => false,
            'sort_order' => 0,
            'is_active' => true,
        ];
    }

    public function percent(string $rate, bool $inclusive = true): static
    {
        return $this->state(fn (): array => ['calculation' => 'percent', 'rate' => $rate, 'amount' => null, 'basis' => null, 'is_inclusive' => $inclusive]);
    }

    /**
     * @param  'per_night'|'per_stay'|'per_person_night'|'per_person_stay'  $basis
     */
    public function fixed(string $amount, string $basis = 'per_person_night', bool $inclusive = false): static
    {
        return $this->state(fn (): array => ['calculation' => 'fixed', 'rate' => null, 'amount' => $amount, 'basis' => $basis, 'is_inclusive' => $inclusive, 'applies_to_extras' => false]);
    }
}
