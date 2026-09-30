<?php

namespace App\Services\Rates;

use App\Enums\PricingMode;
use App\Models\DailyRate;
use App\Models\RatePlan;
use App\Models\RatePlanOccupancyOption;
use App\Models\RateSeason;
use App\Models\RateSeasonPrice;
use App\Support\Hotel\CurrentHotel;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;

/**
 * The one place prices and restrictions are decided (FR-2.5–2.8), for the calendar now, booking
 * quotes (M3) and the Channex sync (M5). Everything is loaded once per call for the whole range.
 *
 * Price of a plan with its own prices, per night (first that exists):
 *   1. the night's calendar override;
 *   2. the season price (its weekend price on a weekend night);
 *   3. the plan's weekend price on a weekend night;
 *   4. the plan's base price.
 * A derived plan (FR-2.7) takes its parent's price for the night ± its adjustment, rounded; its
 * own price overrides are ignored. Occupancy prices (FR-2.6) are the primary price ± each
 * option's adjustment. Restrictions: the night's override, else (derived plans that inherit)
 * the parent's value, else the plan's default.
 */
final class RateResolver
{
    private const RESTRICTIONS = ['min_stay', 'max_stay', 'closed_to_arrival', 'closed_to_departure', 'stop_sell'];

    public function __construct(private readonly CurrentHotel $currentHotel) {}

    /**
     * @param  iterable<RatePlan|int>  $plans
     * @return array<int, array<string, ResolvedRate>> [rate plan id][Y-m-d]
     */
    public function resolve(iterable $plans, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $ids = collect($plans)->map(fn (RatePlan|int $plan): int => $plan instanceof RatePlan ? (int) $plan->getKey() : $plan)->unique()->values();

        if ($ids->isEmpty() || $to->lessThan($from)) {
            return [];
        }

        $plans = RatePlan::query()->with('roomType:id,max_adults')->whereKey($ids)->get()->keyBy('id');
        $parentIds = $plans->pluck('parent_rate_plan_id')->filter()->unique()->diff($plans->keys());
        $all = $plans->union(RatePlan::query()->with('roomType:id,max_adults')->whereKey($parentIds)->get()->keyBy('id'));

        $hotel = $this->currentHotel->hotel();
        $currency = $hotel->currency;
        $weekend = $hotel->weekendNights();

        $options = RatePlanOccupancyOption::query()->whereIn('rate_plan_id', $all->keys())->orderBy('adults')->get()->groupBy('rate_plan_id');
        $seasons = RateSeason::query()->where('is_active', true)
            ->where('first_night', '<=', $to->toDateString())->where('last_night', '>=', $from->toDateString())
            ->get(['id', 'first_night', 'last_night']);
        $seasonPrices = RateSeasonPrice::query()->whereIn('rate_plan_id', $all->keys())->whereIn('rate_season_id', $seasons->modelKeys())->get()
            ->groupBy('rate_plan_id')->map(fn (Collection $rows) => $rows->keyBy('rate_season_id'));
        $overrides = DailyRate::query()->whereIn('rate_plan_id', $all->keys())
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])->get()
            ->groupBy('rate_plan_id')->map(fn (Collection $rows) => $rows->keyBy(fn (DailyRate $rate): string => $rate->date->toDateString()));

        $grid = [];

        foreach (CarbonPeriod::create($from, $to) as $day) {
            $night = $day->toDateString();
            $isWeekend = in_array($day->dayOfWeekIso, $weekend, true);
            $seasonId = $seasons->first(fn (RateSeason $season): bool => $season->first_night->toDateString() <= $night && $season->last_night->toDateString() >= $night)?->id;
            $resolved = [];

            $resolve = function (RatePlan $plan) use (&$resolve, &$resolved, $all, $night, $isWeekend, $seasonId, $seasonPrices, $overrides, $options, $currency): ResolvedRate {
                if (isset($resolved[$plan->id])) {
                    return $resolved[$plan->id];
                }

                /** @var DailyRate|null $override */
                $override = $overrides[$plan->id][$night] ?? null;
                $parent = $plan->isDerived() ? $all->get($plan->parent_rate_plan_id) : null;
                $parentRate = $parent !== null ? $resolve($parent) : null;

                if ($parentRate !== null) {
                    $price = $plan->derivation()->applyTo($parentRate->price);
                    $source = 'derived';
                } else {
                    [$amount, $source] = $this->ownPrice($plan, $override, $seasonPrices[$plan->id][$seasonId] ?? null, $isWeekend);
                    $price = Money::of($amount, $currency);
                }

                $restrictions = [];
                $overridden = [];

                foreach (self::RESTRICTIONS as $field) {
                    $value = $override?->{$field};

                    if ($value !== null) {
                        $overridden[] = $field;
                    } elseif ($parentRate !== null && $plan->inherits_restrictions) {
                        $value = $parentRate->{$this->property($field)};
                    } else {
                        $value = $plan->{'default_'.$field};
                    }

                    $restrictions[$field] = $value;
                }

                if ($override?->price !== null && ! $plan->isDerived()) {
                    array_unshift($overridden, 'price');
                }

                [$primaryAdults, $occupancyPrices] = $this->occupancy($parent ?? $plan, $options, $price);

                return $resolved[$plan->id] = new ResolvedRate(
                    price: $price,
                    occupancyPrices: $occupancyPrices,
                    primaryAdults: $primaryAdults,
                    minStay: (int) $restrictions['min_stay'],
                    maxStay: $restrictions['max_stay'] !== null ? (int) $restrictions['max_stay'] : null,
                    closedToArrival: (bool) $restrictions['closed_to_arrival'],
                    closedToDeparture: (bool) $restrictions['closed_to_departure'],
                    stopSell: (bool) $restrictions['stop_sell'],
                    source: $source,
                    overridden: $overridden,
                );
            };

            foreach ($plans as $plan) {
                $grid[$plan->id][$night] = $resolve($plan);
            }
        }

        return $grid;
    }

    /**
     * @return array{0: string, 1: 'override'|'season'|'season_weekend'|'weekend'|'base'}
     */
    private function ownPrice(RatePlan $plan, ?DailyRate $override, ?RateSeasonPrice $seasonPrice, bool $isWeekend): array
    {
        return match (true) {
            $override?->price !== null => [$override->price, 'override'],
            $seasonPrice !== null && $isWeekend && $seasonPrice->weekend_price !== null => [$seasonPrice->weekend_price, 'season_weekend'],
            $seasonPrice !== null => [$seasonPrice->price, 'season'],
            $isWeekend && $plan->weekend_price !== null => [$plan->weekend_price, 'weekend'],
            default => [(string) $plan->base_price, 'base'],
        };
    }

    /**
     * The primary number of adults and, for per-occupancy plans, the price for each number of
     * adults (the primary price ± the option's adjustment). Per-room plans sell at the room
     * type's maximum adults.
     *
     * @param  Collection<int, Collection<int, RatePlanOccupancyOption>>  $options
     * @return array{0: int, 1: array<int, Money>}
     */
    private function occupancy(RatePlan $pricedPlan, Collection $options, Money $price): array
    {
        $maxAdults = (int) $pricedPlan->roomType->max_adults;

        if ($pricedPlan->pricing_mode !== PricingMode::PerOccupancy) {
            return [$maxAdults, []];
        }

        $planOptions = $options->get($pricedPlan->id, collect());
        $primary = (int) ($planOptions->firstWhere('is_primary', true)?->adults ?? $maxAdults);
        $prices = [];

        foreach ($planOptions as $option) {
            $adjustment = $option->adjustment();
            $prices[$option->adults] = $option->is_primary || $adjustment === null ? $price : $adjustment->applyTo($price);
        }

        return [$primary, $prices];
    }

    private function property(string $field): string
    {
        return lcfirst(str_replace('_', '', ucwords($field, '_')));
    }
}
