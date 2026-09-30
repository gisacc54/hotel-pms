<?php

namespace App\Services\Rates;

use App\Enums\AdjustmentType;
use App\Enums\BulkOperation;
use App\Enums\RateField;
use App\Events\RatesChanged;
use App\Models\DailyRate;
use App\Models\RatePlan;
use App\Models\User;
use App\Support\Activity\ActivityLogger;
use App\Support\Hotel\CurrentHotel;
use App\Support\Hotel\HotelClock;
use App\Support\Money\Adjustment;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Changes prices and restrictions per date (FR-2.8, FR-3.3, FR-3.4) as daily overrides:
 *
 * - applyCells(): the calendar's staged edits, saved together;
 * - applyBulk(): a date range, some weekdays and several lines (plans + field + operation).
 *
 * Each save is one transaction, one activity entry per rate plan (grouped by a batch id, with
 * the user and time: PRD §7.1) and one RatesChanged event for the Channex sync (M5), so a save
 * becomes one batched update (Channex certification tests 2–8). Nights must be inside the
 * horizon (today … today + 729), derived plans take no price of their own, and every resulting
 * price — including derived plans' — must stay above zero.
 */
final class RateEditor
{
    /**
     * The most values one save may change.
     */
    public const MAX_CELLS = 25000;

    /**
     * Per plan, at most this many changed values are listed in the activity log; beyond that
     * the entry holds a count and the date range.
     */
    private const LOGGED_CELLS = 100;

    private const FIELDS = ['price', 'min_stay', 'max_stay', 'closed_to_arrival', 'closed_to_departure', 'stop_sell'];

    public function __construct(
        private readonly RateResolver $resolver,
        private readonly HotelClock $clock,
        private readonly CurrentHotel $currentHotel,
        private readonly ActivityLogger $activity,
    ) {}

    /**
     * @param  list<array{rate_plan_id: int|string, date: string, field: string, value: mixed}>  $changes  a null value = back to the plan's rules
     * @return int the number of values that changed
     *
     * @throws ValidationException
     */
    public function applyCells(array $changes, ?User $actor): int
    {
        $cells = [];

        foreach ($changes as $change) {
            $field = RateField::from($change['field']);
            $cells[(int) $change['rate_plan_id']][$change['date']][$field->value] = $this->normalize($field, $change['value']);
        }

        return $this->persist($cells, 'rates.updated', [], $actor, 'calendar');
    }

    /**
     * @param  array{from: string, to: string, weekdays: list<int>, lines: list<array{rate_plan_ids: list<int|string>, field: string, operation: string, value?: mixed}>}  $data
     * @return int the number of values that changed
     *
     * @throws ValidationException
     */
    public function applyBulk(array $data, ?User $actor): int
    {
        $from = CarbonImmutable::createFromFormat('!Y-m-d', $data['from']);
        $to = CarbonImmutable::createFromFormat('!Y-m-d', $data['to']);
        $weekdays = array_map('intval', $data['weekdays']);
        $nights = collect(CarbonPeriod::create($from, $to))
            ->filter(fn ($day): bool => in_array($day->dayOfWeekIso, $weekdays, true))
            ->map(fn ($day): string => $day->toDateString())
            ->values()
            ->all();

        if ($nights === []) {
            return 0;
        }

        $relativePlans = collect($data['lines'])
            ->filter(fn (array $line): bool => $line['field'] === RateField::Price->value && ! in_array($line['operation'], [BulkOperation::Set->value, BulkOperation::Clear->value], true))
            ->flatMap(fn (array $line): array => $line['rate_plan_ids'])
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values();
        $current = $relativePlans->isEmpty() ? [] : $this->resolver->resolve($relativePlans->all(), $from, $to);
        $cells = [];

        foreach ($data['lines'] as $index => $line) {
            $field = RateField::from($line['field']);
            $operation = BulkOperation::from($line['operation']);

            foreach ($line['rate_plan_ids'] as $planId) {
                foreach ($nights as $night) {
                    $cells[(int) $planId][$night][$field->value] = match ($operation) {
                        BulkOperation::Clear => null,
                        BulkOperation::Set => $this->normalize($field, $line['value'] ?? null),
                        default => $this->relativePrice($current[(int) $planId][$night]->price, $operation, (string) $line['value'], "lines.{$index}.value", $night),
                    };
                }
            }
        }

        return $this->persist($cells, 'rates.bulk_updated', [
            'from' => $data['from'],
            'to' => $data['to'],
            'weekdays' => $weekdays,
            'lines' => count($data['lines']),
        ], $actor, 'bulk');
    }

    /**
     * @param  array<int, array<string, array<string, mixed>>>  $cells  [plan id][night][field] => value
     * @param  array<string, mixed>  $properties
     *
     * @throws ValidationException
     */
    private function persist(array $cells, string $event, array $properties, ?User $actor, string $reason): int
    {
        $count = array_sum(array_map(fn (array $nights): int => array_sum(array_map('count', $nights)), $cells));

        if ($count > self::MAX_CELLS) {
            throw ValidationException::withMessages(['changes' => __('rates.errors.too_many', ['max' => number_format(self::MAX_CELLS)])]);
        }

        $plans = RatePlan::query()->with('roomType:id,code')->whereKey(array_keys($cells))->get()->keyBy('id');

        if ($plans->count() !== count($cells)) {
            throw ValidationException::withMessages(['changes' => __('rates.errors.unknown_plan')]);
        }

        $this->assertInHorizon(array_keys(array_merge(...array_values($cells))));

        foreach ($cells as $planId => $nights) {
            if ($plans[$planId]->isDerived() && collect($nights)->contains(fn (array $fields): bool => ($fields['price'] ?? null) !== null)) {
                throw ValidationException::withMessages(['changes' => __('rates.errors.derived_price', ['plan' => $plans[$planId]->name])]);
            }
        }

        return DB::transaction(function () use ($cells, $plans, $event, $properties, $actor, $reason): int {
            $existing = DailyRate::query()
                ->whereIn('rate_plan_id', array_keys($cells))
                ->whereIn('date', array_keys(array_merge(...array_values($cells))))
                ->get()
                ->groupBy('rate_plan_id')
                ->map(fn (Collection $rows) => $rows->keyBy(fn (DailyRate $rate): string => $rate->date->toDateString()));

            $now = now();
            $batch = (string) Str::uuid();
            $hotelId = $this->currentHotel->id();
            $rows = [];
            $emptied = [];
            $changedPlans = [];
            $nights = [];

            foreach ($cells as $planId => $planNights) {
                $old = [];
                $new = [];

                foreach ($planNights as $night => $fields) {
                    /** @var DailyRate|null $row */
                    $row = $existing[$planId][$night] ?? null;
                    $before = array_combine(self::FIELDS, array_map(fn (string $field): mixed => $row?->{$field}, self::FIELDS));
                    $after = [...$before, ...$fields];

                    foreach ($fields as $field => $value) {
                        if ($before[$field] !== $value) {
                            $old["{$night}.{$field}"] = $before[$field];
                            $new["{$night}.{$field}"] = $value;
                        }
                    }

                    if ($after === $before) {
                        continue;
                    }

                    if ($after['min_stay'] !== null && $after['max_stay'] !== null && $after['max_stay'] < $after['min_stay']) {
                        throw ValidationException::withMessages(['changes' => __('rates.errors.max_below_min', ['night' => $night, 'plan' => $plans[$planId]->name])]);
                    }

                    $nights[] = $night;

                    if (array_filter($after, fn (mixed $value): bool => $value !== null) === []) {
                        if ($row !== null) {
                            $emptied[] = $row->id;
                        }

                        continue;
                    }

                    $rows[] = [
                        'hotel_id' => $hotelId,
                        'rate_plan_id' => $planId,
                        'date' => $night,
                        ...$after,
                        'updated_by' => $actor?->id,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }

                if ($new !== []) {
                    $changedPlans[$planId] = [$old, $new];
                }
            }

            foreach (array_chunk($rows, 500) as $chunk) {
                DB::table('daily_rates')->upsert($chunk, ['rate_plan_id', 'date'], [...self::FIELDS, 'updated_by', 'updated_at']);
            }

            if ($emptied !== []) {
                DailyRate::query()->whereKey($emptied)->delete();
            }

            if ($changedPlans === []) {
                return 0;
            }

            sort($nights);
            [$first, $last] = [reset($nights), end($nights)];
            $affected = RatePlan::query()
                ->where(fn ($query) => $query->whereKey(array_keys($changedPlans))->orWhereIn('parent_rate_plan_id', array_keys($changedPlans)))
                ->orderBy('id')
                ->pluck('id')
                ->all();

            $this->assertPricesPositive($affected, $first, $last);

            $changed = 0;

            foreach ($changedPlans as $planId => [$old, $new]) {
                $changed += count($new);
                $listed = count($new) <= self::LOGGED_CELLS;

                $this->activity->log(
                    $event,
                    $plans[$planId],
                    $listed ? $old : null,
                    $listed ? $new : null,
                    [...$properties, 'values' => count($new), 'first_night' => $first, 'last_night' => $last],
                    $actor,
                    batchId: $batch,
                );
            }

            RatesChanged::dispatch($this->currentHotel->id(), $affected, $first, $last, $reason);

            return $changed;
        });
    }

    private function normalize(RateField $field, mixed $value): mixed
    {
        if ($value === null || $value === '') {
            return null;
        }

        return match ($field) {
            RateField::Price => $this->columnValue(Money::of((string) $value, $this->currentHotel->hotel()->currency)),
            RateField::MinStay, RateField::MaxStay => (int) $value,
            default => filter_var($value, FILTER_VALIDATE_BOOL),
        };
    }

    /**
     * @throws ValidationException
     */
    private function relativePrice(Money $current, BulkOperation $operation, string $value, string $errorKey, string $night): string
    {
        $price = match ($operation) {
            BulkOperation::IncreasePercent => Adjustment::of(AdjustmentType::Percent, $value)->applyTo($current),
            BulkOperation::DecreasePercent => Adjustment::of(AdjustmentType::Percent, '-'.$value)->applyTo($current),
            BulkOperation::IncreaseAmount => $current->plus(Money::of($value, $current->currency)),
            BulkOperation::DecreaseAmount => $current->minus(Money::of($value, $current->currency)),
            default => $current,
        };

        if (! $price->isPositive()) {
            throw ValidationException::withMessages([$errorKey => __('rates.errors.price_not_positive_night', ['night' => $night])]);
        }

        return $this->columnValue($price);
    }

    /**
     * A price as the numeric(15,2) column returns it ("90001.00" for 90,001 UGX), so unchanged
     * values compare equal.
     */
    private function columnValue(Money $price): string
    {
        return (string) $price->amount()->toScale(2);
    }

    /**
     * @param  list<string>  $nights
     *
     * @throws ValidationException
     */
    private function assertInHorizon(array $nights): void
    {
        $first = $this->clock->today()->toDateString();
        $last = $this->clock->horizonEnd()->toDateString();

        foreach ($nights as $night) {
            if ($night < $first || $night > $last) {
                throw ValidationException::withMessages(['changes' => __('rates.errors.horizon', ['first' => $first, 'last' => $last])]);
            }
        }
    }

    /**
     * @param  list<int>  $planIds
     *
     * @throws ValidationException
     */
    private function assertPricesPositive(array $planIds, string $first, string $last): void
    {
        $grid = $this->resolver->resolve($planIds, CarbonImmutable::createFromFormat('!Y-m-d', $first), CarbonImmutable::createFromFormat('!Y-m-d', $last));

        foreach ($grid as $nights) {
            foreach ($nights as $night => $rate) {
                foreach ([$rate->price, ...array_values($rate->occupancyPrices)] as $price) {
                    if (! $price->isPositive()) {
                        throw ValidationException::withMessages(['changes' => __('rates.errors.price_not_positive_night', ['night' => $night])]);
                    }
                }
            }
        }
    }
}
