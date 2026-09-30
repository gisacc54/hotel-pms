<?php

namespace App\Services\Pricing;

use App\Models\Tax;
use App\Support\Hotel\CurrentHotel;

/**
 * The hotel's active taxes for rooms or for extras, in their display order.
 */
final class TaxRules
{
    public function __construct(private readonly CurrentHotel $currentHotel) {}

    /**
     * @return list<TaxRule>
     */
    public function forRooms(): array
    {
        return $this->load('applies_to_rooms');
    }

    /**
     * @return list<TaxRule>
     */
    public function forExtras(): array
    {
        return $this->load('applies_to_extras');
    }

    /**
     * @return list<TaxRule>
     */
    private function load(string $column): array
    {
        $currency = $this->currentHotel->hotel()->currency;

        return Tax::query()->where('is_active', true)->where($column, true)->orderBy('sort_order')->orderBy('id')->get()
            ->map(fn (Tax $tax): TaxRule => TaxRule::fromModel($tax, $currency))
            ->all();
    }
}
