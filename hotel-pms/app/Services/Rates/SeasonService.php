<?php

namespace App\Services\Rates;

use App\Events\RatesChanged;
use App\Models\RatePlan;
use App\Models\RateSeason;
use App\Models\RateSeasonPrice;
use App\Support\Activity\ActivityLogger;
use App\Support\Hotel\CurrentHotel;
use App\Support\Hotel\HotelClock;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Seasons (FR-2.5). A season and its prices are saved together; active seasons may not overlap
 * (checked here with the clashing season's name; a database exclusion constraint is the
 * backstop). Price changes are logged as "rate_season.prices_updated" and announced with
 * RatesChanged over the season's nights (old and new) inside the horizon.
 */
final class SeasonService
{
    public function __construct(
        private readonly HotelClock $clock,
        private readonly CurrentHotel $currentHotel,
        private readonly ActivityLogger $activity,
    ) {}

    /**
     * @param  array{name: string, first_night: string, last_night: string, is_active: bool, prices?: list<array{rate_plan_id: int, price: string, weekend_price: ?string}>}  $data
     *
     * @throws ValidationException
     */
    public function save(?RateSeason $season, array $data): RateSeason
    {
        $season ??= new RateSeason;
        $before = $season->exists ? [$season->first_night->toDateString(), $season->last_night->toDateString()] : null;

        if ($data['is_active']) {
            $this->assertNoOverlap($season, $data['first_night'], $data['last_night']);
        }

        try {
            return DB::transaction(function () use ($season, $data, $before): RateSeason {
                $season->fill(Arr::only($data, ['name', 'first_night', 'last_night', 'is_active']))->save();
                [$oldPrices, $newPrices, $planIds] = $this->syncPrices($season, $data['prices'] ?? []);

                if ($oldPrices !== $newPrices) {
                    $this->activity->log('rate_season.prices_updated', $season, $oldPrices ?: null, $newPrices ?: null);
                }

                $this->announce($planIds, [$before, [$data['first_night'], $data['last_night']]]);

                return $season;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => __('validation.unique', ['attribute' => __('validation.attributes.name')])]);
        } catch (QueryException $e) {
            if ($e->getCode() === '23P01') {
                throw ValidationException::withMessages(['first_night' => __('seasons.errors.overlap_generic')]);
            }

            throw $e;
        }
    }

    public function delete(RateSeason $season): void
    {
        DB::transaction(function () use ($season): void {
            $planIds = RateSeasonPrice::query()->where('rate_season_id', $season->id)->pluck('rate_plan_id')->all();
            $nights = [$season->first_night->toDateString(), $season->last_night->toDateString()];

            $season->delete();
            $this->announce($planIds, [$nights]);
        });
    }

    /**
     * @throws ValidationException
     */
    private function assertNoOverlap(RateSeason $season, string $first, string $last): void
    {
        $clash = RateSeason::query()
            ->where('is_active', true)
            ->when($season->exists, fn ($query) => $query->whereKeyNot($season->id))
            ->where('first_night', '<=', $last)
            ->where('last_night', '>=', $first)
            ->first(['id', 'name']);

        if ($clash !== null) {
            throw ValidationException::withMessages(['first_night' => __('seasons.errors.overlap', ['name' => $clash->name])]);
        }
    }

    /**
     * @param  list<array{rate_plan_id: int, price: string, weekend_price: ?string}>  $rows
     * @return array{0: array<string, string>, 1: array<string, string>, 2: list<int>} old and new prices by plan label, and every plan touched
     */
    private function syncPrices(RateSeason $season, array $rows): array
    {
        $existing = RateSeasonPrice::query()->where('rate_season_id', $season->id)->get()->keyBy('rate_plan_id');
        $wanted = collect($rows)->keyBy(fn (array $row): int => (int) $row['rate_plan_id']);
        $labels = RatePlan::query()->with('roomType:id,code')->whereKey($existing->keys()->merge($wanted->keys())->unique())->get()
            ->mapWithKeys(fn (RatePlan $plan): array => [$plan->id => "{$plan->name} ({$plan->roomType->code})"]);

        $describe = fn (?string $price, ?string $weekend): string => $weekend !== null ? "{$price} / {$weekend}" : (string) $price;
        $old = $existing->mapWithKeys(fn (RateSeasonPrice $row, int $planId): array => [$labels[$planId] => $describe($row->price, $row->weekend_price)])->all();

        RateSeasonPrice::query()->where('rate_season_id', $season->id)->whereNotIn('rate_plan_id', $wanted->keys()->all())->delete();

        foreach ($wanted as $planId => $row) {
            $price = $existing->get($planId) ?? new RateSeasonPrice;
            $price->forceFill(['rate_season_id' => $season->id, 'rate_plan_id' => $planId, 'price' => $row['price'], 'weekend_price' => $row['weekend_price']])->save();
        }

        $new = RateSeasonPrice::query()->where('rate_season_id', $season->id)->get()
            ->mapWithKeys(fn (RateSeasonPrice $row): array => [$labels[$row->rate_plan_id] => $describe($row->price, $row->weekend_price)])->all();
        ksort($old);
        ksort($new);

        return [$old, $new, $existing->keys()->merge($wanted->keys())->unique()->values()->all()];
    }

    /**
     * Announce the change for the plans (and their derived plans) over each range, clamped to
     * today … the end of the horizon; ranges entirely in the past are skipped.
     *
     * @param  list<int>  $planIds
     * @param  list<array{0: string, 1: string}|null>  $ranges
     */
    private function announce(array $planIds, array $ranges): void
    {
        if ($planIds === []) {
            return;
        }

        $ids = RatePlan::query()->where(fn ($query) => $query->whereKey($planIds)->orWhereIn('parent_rate_plan_id', $planIds))->orderBy('id')->pluck('id')->all();
        $today = $this->clock->today();
        $end = $this->clock->horizonEnd();

        foreach (array_filter($ranges) as [$first, $last]) {
            $from = CarbonImmutable::createFromFormat('!Y-m-d', $first)->max($today);
            $to = CarbonImmutable::createFromFormat('!Y-m-d', $last)->min($end);

            if ($from->lessThanOrEqualTo($to)) {
                RatesChanged::dispatch($this->currentHotel->id(), $ids, $from->toDateString(), $to->toDateString(), 'season');
            }
        }
    }
}
