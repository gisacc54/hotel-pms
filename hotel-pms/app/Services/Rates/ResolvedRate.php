<?php

namespace App\Services\Rates;

use App\Support\Money\Money;

/**
 * One rate plan on one night: the price (at the primary occupancy), the price per number of
 * adults for per-occupancy plans, the restrictions in force, where the price came from and which
 * values were set for this night only (calendar overrides).
 */
final class ResolvedRate
{
    /**
     * @param  array<int, Money>  $occupancyPrices  adults => price (per-occupancy plans only)
     * @param  'override'|'season'|'season_weekend'|'weekend'|'base'|'derived'  $source
     * @param  list<string>  $overridden  RateField values set on this night
     */
    public function __construct(
        public readonly Money $price,
        public readonly array $occupancyPrices,
        public readonly int $primaryAdults,
        public readonly int $minStay,
        public readonly ?int $maxStay,
        public readonly bool $closedToArrival,
        public readonly bool $closedToDeparture,
        public readonly bool $stopSell,
        public readonly string $source,
        public readonly array $overridden,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'price' => $this->price->toDecimal(),
            'occupancy_prices' => array_map(fn (Money $price): string => $price->toDecimal(), $this->occupancyPrices),
            'min_stay' => $this->minStay,
            'max_stay' => $this->maxStay,
            'closed_to_arrival' => $this->closedToArrival,
            'closed_to_departure' => $this->closedToDeparture,
            'stop_sell' => $this->stopSell,
            'source' => $this->source,
            'overridden' => $this->overridden,
        ];
    }
}
