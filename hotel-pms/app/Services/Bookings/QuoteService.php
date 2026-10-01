<?php

namespace App\Services\Bookings;

use App\Models\Booking;
use App\Models\RatePlan;
use App\Services\Inventory\AvailabilityService;
use App\Services\Pricing\TaxCalculator;
use App\Services\Pricing\TaxRules;
use App\Services\Rates\RateResolver;
use App\Services\Rates\ResolvedRate;
use App\Support\Hotel\CurrentHotel;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\DB;

/**
 * Prices a booking before it is saved and again when it is saved (FR-4.1, FR-4.7), so the
 * browser never does money maths and nobody can post a price:
 *
 * - each night at the rate plan's resolved price for the room's adults (FR-2.6);
 * - taxes for the stay (FR-2.10);
 * - warnings for restrictions (minimum/maximum stay on the arrival night, closed to arrival or
 *   departure, stop sell) — staff may still book (agreed default);
 * - errors when a room type has fewer rooms left than the booking needs on a night (FR-4.11),
 *   counting a booking being changed as free.
 */
final class QuoteService
{
    public function __construct(
        private readonly RateResolver $resolver,
        private readonly AvailabilityService $availability,
        private readonly TaxCalculator $taxes,
        private readonly TaxRules $taxRules,
        private readonly CurrentHotel $currentHotel,
    ) {}

    /**
     * @param  list<array{room_type_id: int|string, rate_plan_id: int|string, arrival: string, departure: string, adults: int|string, children?: int|string|null, infants?: int|string|null}>  $rooms
     * @param  Booking|null  $changing  a booking being modified: its own nights count as free
     */
    public function quote(array $rooms, ?Booking $changing = null): Quote
    {
        $currency = $this->currentHotel->hotel()->currency;
        $rules = $this->taxRules->forRooms();
        $plans = RatePlan::query()->whereKey(array_map(fn (array $room): int => (int) $room['rate_plan_id'], $rooms))->get()->keyBy('id');

        $rooms = array_map(fn (array $room): array => [
            'room_type_id' => (int) $room['room_type_id'],
            'rate_plan_id' => (int) $room['rate_plan_id'],
            'arrival' => (string) $room['arrival'],
            'departure' => (string) $room['departure'],
            'adults' => max(1, (int) $room['adults']),
            'children' => max(0, (int) ($room['children'] ?? 0)),
            'infants' => max(0, (int) ($room['infants'] ?? 0)),
        ], $rooms);

        [$from, $to] = $this->range($rooms);
        $rates = $this->resolver->resolve($plans->keys()->all(), $from, $to);
        $priced = [];

        foreach ($rooms as $room) {
            $nights = $this->nights($room['arrival'], $room['departure']);
            $planRates = $rates[$room['rate_plan_id']] ?? [];
            $prices = array_map(fn (string $night): array => [
                'date' => $night,
                'price' => $this->priceFor($planRates[$night], $room['adults']),
                'adults' => $room['adults'],
            ], $nights);
            $amount = Money::sum(array_column($prices, 'price'), $currency);

            $priced[] = [
                ...$room,
                'nights' => $prices,
                'amount' => $amount,
                'taxes' => $this->taxes->forStay(array_column($prices, 'price') ?: [Money::zero($currency)], $rules, $room['adults'] + $room['children']),
                'warnings' => $this->warnings($planRates, $room, $nights),
            ];
        }

        return new Quote($priced, $this->availabilityErrors($rooms, $changing), $currency);
    }

    /**
     * The price for this many adults: per-occupancy plans use the closest priced occupancy.
     */
    private function priceFor(ResolvedRate $rate, int $adults): Money
    {
        if ($rate->occupancyPrices === []) {
            return $rate->price;
        }

        $occupancies = array_keys($rate->occupancyPrices);
        $fitting = array_values(array_filter($occupancies, fn (int $occupancy): bool => $occupancy >= $adults));

        return $rate->occupancyPrices[$fitting === [] ? max($occupancies) : min($fitting)];
    }

    /**
     * @param  array<string, ResolvedRate>  $planRates  night => rate, including the departure date
     * @param  array{arrival: string, departure: string}  $room
     * @param  list<string>  $nights
     * @return list<array{code: string, params: array<string, mixed>}>
     */
    private function warnings(array $planRates, array $room, array $nights): array
    {
        $arrival = $planRates[$room['arrival']] ?? null;
        $departure = $planRates[$room['departure']] ?? null;
        $count = count($nights);
        $warnings = [];

        if ($arrival !== null && $count < $arrival->minStay) {
            $warnings[] = ['code' => 'min_stay', 'params' => ['nights' => $arrival->minStay]];
        }

        if ($arrival?->maxStay !== null && $count > $arrival->maxStay) {
            $warnings[] = ['code' => 'max_stay', 'params' => ['nights' => $arrival->maxStay]];
        }

        if ($arrival?->closedToArrival) {
            $warnings[] = ['code' => 'closed_to_arrival', 'params' => ['date' => $room['arrival']]];
        }

        if ($departure?->closedToDeparture) {
            $warnings[] = ['code' => 'closed_to_departure', 'params' => ['date' => $room['departure']]];
        }

        $closed = array_values(array_filter($nights, fn (string $night): bool => (bool) ($planRates[$night] ?? null)?->stopSell));

        if ($closed !== []) {
            $warnings[] = ['code' => 'stop_sell', 'params' => ['dates' => $closed]];
        }

        return $warnings;
    }

    /**
     * Nights where a room type has fewer free rooms than this booking asks for.
     *
     * @param  list<array{room_type_id: int, arrival: string, departure: string}>  $rooms
     * @return list<array{code: string, params: array<string, mixed>}>
     */
    private function availabilityErrors(array $rooms, ?Booking $changing): array
    {
        $needed = [];

        foreach ($rooms as $room) {
            foreach ($this->nights($room['arrival'], $room['departure']) as $night) {
                $needed[$room['room_type_id']][$night] = ($needed[$room['room_type_id']][$night] ?? 0) + 1;
            }
        }

        [$from, $to] = $this->range($rooms);
        $grid = $this->availability->forRange($from, $to, array_keys($needed));
        $own = $changing ? $this->ownNights($changing) : [];
        $errors = [];

        foreach ($needed as $typeId => $nights) {
            $short = [];

            foreach ($nights as $night => $count) {
                $free = ($grid[$typeId][$night]['available'] ?? 0) + ($own[$typeId][$night] ?? 0);

                if ($free < $count) {
                    $short[] = $night;
                }
            }

            if ($short !== []) {
                $errors[] = ['code' => 'no_availability', 'params' => ['room_type_id' => $typeId, 'dates' => $short]];
            }
        }

        return $errors;
    }

    /**
     * The nights a booking being changed holds now, by the type they count against.
     *
     * @return array<int, array<string, int>>
     */
    private function ownNights(Booking $booking): array
    {
        if (! $booking->status->holdsRooms()) {
            return [];
        }

        $rows = DB::select(<<<'SQL'
            SELECT coalesce(assigned.room_type_id, n.room_type_id) AS room_type_id, n.date::text AS night, count(*) AS n
            FROM booking_room_nights AS n
            JOIN booking_rooms AS br ON br.id = n.booking_room_id AND br.status = 'active'
            LEFT JOIN room_assignments AS a ON a.booking_room_id = br.id AND a.released_at IS NULL AND a.stay @> n.date
            LEFT JOIN rooms AS assigned ON assigned.id = a.room_id
            WHERE n.hotel_id = ? AND n.booking_id = ?
            GROUP BY 1, 2
            SQL, [$this->currentHotel->id(), $booking->id]);

        $held = [];

        foreach ($rows as $row) {
            $held[(int) $row->room_type_id][$row->night] = (int) $row->n;
        }

        return $held;
    }

    /**
     * @return list<string> the nights of a stay (arrival … the night before departure)
     */
    private function nights(string $arrival, string $departure): array
    {
        $first = CarbonImmutable::createFromFormat('!Y-m-d', $arrival);
        $last = CarbonImmutable::createFromFormat('!Y-m-d', $departure)->subDay();

        return $last->lessThan($first) ? [] : array_map(fn ($day): string => $day->toDateString(), iterator_to_array(CarbonPeriod::create($first, $last)));
    }

    /**
     * From the first arrival to the last departure (included: closed-to-departure is read there).
     *
     * @param  list<array{arrival: string, departure: string}>  $rooms
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function range(array $rooms): array
    {
        return [
            CarbonImmutable::createFromFormat('!Y-m-d', min(array_column($rooms, 'arrival'))),
            CarbonImmutable::createFromFormat('!Y-m-d', max(array_column($rooms, 'departure'))),
        ];
    }
}
