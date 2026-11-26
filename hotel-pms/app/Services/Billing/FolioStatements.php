<?php

namespace App\Services\Billing;

use App\Enums\BookingRoomStatus;
use App\Enums\BookingStatus;
use App\Enums\FolioLineType;
use App\Models\Booking;
use App\Models\BookingRoom;
use App\Models\BookingRoomNight;
use App\Models\Folio;
use App\Models\FolioLine;
use App\Models\Payment;
use App\Models\RatePlan;
use App\Models\RoomAssignment;
use App\Support\Hotel\HotelClock;
use App\Support\Money\Money;
use Illuminate\Support\Collection;
use LogicException;

/**
 * Builds a booking's bills (FR-7.1) from what the booking records, so the bill always matches it:
 *
 * - room charges: the nights of its active rooms with the taxes they were priced with, one line
 *   per run of nights at the same price, rate plan and room; a cancelled or no-show booking is
 *   charged its fee instead;
 * - extras and discounts posted to the bill, with their corrections;
 * - the bill's payments, refunds and reversals.
 *
 * A booking room's nights go to the bill it is routed to; everything else names its bill.
 */
final class FolioStatements
{
    private const KIND_ORDER = [StatementLine::ROOM => 0, StatementLine::FEE => 1, StatementLine::EXTRA => 2, StatementLine::DISCOUNT => 3];

    public function __construct(private readonly HotelClock $clock) {}

    /**
     * @return list<FolioStatement> every bill of the booking, the main bill first
     */
    public function forBooking(Booking $booking): array
    {
        $main = Folio::main($booking);
        $folios = Folio::query()->where('booking_id', $booking->id)->orderBy('position')->get();
        $currency = $booking->currency;
        $lines = [];

        if (! in_array($booking->status, [BookingStatus::Cancelled, BookingStatus::NoShow], true)) {
            foreach ($this->roomLines($booking, $currency) as [$folioId, $line]) {
                $lines[$folioId ?? $main->id][] = $line;
            }
        } elseif ($booking->cancellation_fee !== null && Money::of($booking->cancellation_fee, $currency)->isPositive()) {
            $lines[$main->id][] = $this->feeLine($booking, $currency);
        }

        foreach ($this->postedLines($booking) as [$folioId, $line]) {
            $lines[$folioId][] = $line;
        }

        $payments = Payment::query()->where('booking_id', $booking->id)->with('receiver:id,name')->orderBy('created_at')->orderBy('id')->get()->groupBy('folio_id');

        return $folios->map(fn (Folio $folio): FolioStatement => new FolioStatement(
            $folio,
            $currency,
            $this->sorted($lines[$folio->id] ?? []),
            ($payments->get($folio->id) ?? collect())->values()->all(),
            $booking->isPrepaidByOta(),
        ))->values()->all();
    }

    public function forFolio(Folio $folio): FolioStatement
    {
        foreach ($this->forBooking($folio->booking) as $statement) {
            if ($statement->folio->id === $folio->id) {
                return $statement;
            }
        }

        throw new LogicException("Bill {$folio->id} not found.");
    }

    /**
     * @return list<array{0: int|null, 1: StatementLine}> bill id (null = main) and line
     */
    private function roomLines(Booking $booking, string $currency): array
    {
        $rooms = BookingRoom::query()->where('booking_id', $booking->id)->where('status', BookingRoomStatus::Active->value)
            ->with('roomType:id,name')->orderBy('position')->orderBy('id')->get()->keyBy('id');

        if ($rooms->isEmpty()) {
            return [];
        }

        $nights = BookingRoomNight::query()->whereIn('booking_room_id', $rooms->keys())->orderBy('date')->get();
        $plans = RatePlan::query()->whereKey($nights->pluck('rate_plan_id')->filter()->unique()->values())->pluck('name', 'id');
        $segments = RoomAssignment::query()->whereIn('booking_room_id', $rooms->keys())->whereNull('released_at')->with('room:id,number')->get()->groupBy('booking_room_id');
        $byRoom = $nights->groupBy('booking_room_id');
        $result = [];

        foreach ($rooms as $room) {
            $run = null;

            foreach ($byRoom->get($room->id) ?? [] as $night) {
                $number = $this->roomNumberOn($segments->get($room->id), $night->date->toDateString());
                $key = [(string) $night->price, $night->rate_plan_id, $number];

                if ($run !== null && $run['key'] === $key) {
                    $run['nights'][] = $night;

                    continue;
                }

                if ($run !== null) {
                    $result[] = [$room->folio_id, $this->roomLine($room, $run, $plans, $currency)];
                }

                $run = ['key' => $key, 'number' => $number, 'plan' => $night->rate_plan_id, 'nights' => [$night]];
            }

            if ($run !== null) {
                $result[] = [$room->folio_id, $this->roomLine($room, $run, $plans, $currency)];
            }
        }

        return $result;
    }

    /**
     * @param  array{number: string|null, plan: int|null, nights: list<BookingRoomNight>}  $run
     * @param  Collection<int, string>  $plans
     */
    private function roomLine(BookingRoom $room, array $run, Collection $plans, string $currency): StatementLine
    {
        $nights = $run['nights'];
        $count = count($nights);
        $money = fn (string $column): Money => Money::sum(array_map(fn (BookingRoomNight $night): Money => Money::of((string) $night->{$column}, $currency), $nights), $currency);
        $replace = ['type' => $room->roomType?->name ?? '', 'plan' => $plans[$run['plan']] ?? ''];

        return new StatementLine(
            StatementLine::ROOM,
            $nights[0]->date->toDateString(),
            $count > 1 ? $nights[$count - 1]->date->toDateString() : null,
            $run['number'] !== null ? __('billing.lines.room_numbered', [...$replace, 'number' => $run['number']]) : __('billing.lines.room', $replace),
            $count,
            Money::of((string) $nights[0]->price, $currency),
            $money('price'),
            $money('tax_included'),
            $money('tax_added'),
            self::sumTaxes(array_map(fn (BookingRoomNight $night): array => $night->taxes ?? [], $nights), $currency),
        );
    }

    /**
     * @param  Collection<int, RoomAssignment>|null  $segments
     */
    private function roomNumberOn(?Collection $segments, string $date): ?string
    {
        foreach ($segments ?? [] as $segment) {
            [$from, $until] = $segment->bounds();

            if ($from <= $date && $date < $until) {
                return $segment->room?->number;
            }
        }

        return null;
    }

    private function feeLine(Booking $booking, string $currency): StatementLine
    {
        $noShow = $booking->status === BookingStatus::NoShow;
        $at = $noShow ? $booking->no_show_at : $booking->cancelled_at;
        $fee = Money::of($booking->cancellation_fee, $currency);

        return new StatementLine(
            StatementLine::FEE,
            $at?->setTimezone($this->clock->timezone())->toDateString() ?? $booking->arrival->toDateString(),
            null,
            __($noShow ? 'billing.lines.no_show_fee' : 'billing.lines.cancellation_fee'),
            1,
            $fee,
            $fee,
            Money::zero($currency),
            Money::zero($currency),
            [],
        );
    }

    /**
     * @return list<array{0: int, 1: StatementLine}>
     */
    private function postedLines(Booking $booking): array
    {
        $rows = FolioLine::query()->where('booking_id', $booking->id)->with('creator:id,name')->orderBy('service_date')->orderBy('id')->get();
        $reversed = $rows->whereNotNull('reverses_id')->pluck('reverses_id')->flip();

        return $rows->map(fn (FolioLine $row): array => [$row->folio_id, new StatementLine(
            $row->type === FolioLineType::Discount ? StatementLine::DISCOUNT : StatementLine::EXTRA,
            $row->service_date->toDateString(),
            null,
            $row->description,
            $row->quantity,
            Money::of($row->unit_price, $row->currency),
            Money::of($row->amount, $row->currency),
            Money::of($row->tax_included, $row->currency),
            Money::of($row->tax_added, $row->currency),
            $row->taxes ?? [],
            lineId: $row->id,
            reversesId: $row->reverses_id,
            reversed: $reversed->has($row->id),
            reason: $row->reason,
            postedBy: $row->creator?->name,
            postedAt: $row->created_at?->toIso8601String(),
        )])->all();
    }

    /**
     * Tax lines of several charges summed per tax, in the order they first appear.
     *
     * @param  list<list<array{tax_id: int, name: string, inclusive: bool, amount: string}>>  $lists
     * @return list<array{tax_id: int, name: string, inclusive: bool, amount: string}>
     */
    public static function sumTaxes(array $lists, string $currency): array
    {
        $taxes = [];

        foreach ($lists as $list) {
            foreach ($list as $tax) {
                $key = $tax['tax_id'].($tax['inclusive'] ? '-in' : '-add');
                $amount = Money::of($tax['amount'], $currency);
                $taxes[$key] = isset($taxes[$key])
                    ? [...$taxes[$key], 'amount' => Money::of($taxes[$key]['amount'], $currency)->plus($amount)->toDecimal()]
                    : ['tax_id' => (int) $tax['tax_id'], 'name' => $tax['name'], 'inclusive' => (bool) $tax['inclusive'], 'amount' => $amount->toDecimal()];
            }
        }

        return array_values($taxes);
    }

    /**
     * @param  list<StatementLine>  $lines
     * @return list<StatementLine>
     */
    private function sorted(array $lines): array
    {
        usort($lines, fn (StatementLine $a, StatementLine $b): int => [$a->date, self::KIND_ORDER[$a->kind], $a->lineId ?? 0]
            <=> [$b->date, self::KIND_ORDER[$b->kind], $b->lineId ?? 0]);

        return $lines;
    }
}
