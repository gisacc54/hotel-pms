<?php

namespace App\Services\Bookings;

use App\Enums\BookingRoomStatus;
use App\Enums\BookingStatus;
use App\Enums\PaymentCollect;
use App\Enums\PaymentStatus;
use App\Models\Booking;
use App\Models\BookingGuest;
use App\Models\BookingRoom;
use App\Models\Guest;
use App\Models\RatePlan;
use App\Models\RoomAssignment;
use App\Models\RoomType;
use App\Models\User;
use App\Notifications\BookingConfirmation;
use App\Services\Guests\GuestService;
use App\Services\Inventory\InventoryTransaction;
use App\Services\Inventory\NoAvailability;
use App\Services\Pricing\TaxCalculator;
use App\Services\Pricing\TaxRules;
use App\Support\Activity\ActivityLogger;
use App\Support\Hotel\HotelClock;
use App\Support\Money\Money;
use App\Support\Numbers\DocumentNumbers;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Direct bookings and their changes (FR-4.1, FR-4.3, FR-4.7, FR-4.9, FR-4.13, FR-4.15). A booking
 * is priced by QuoteService on the server, then written in one InventoryTransaction (rule 8): the
 * room types it uses are locked, a change that would oversell a night is refused (FR-4.11), the
 * number is taken gapless, and AvailabilityChanged is dispatched for the Channex sync (M5).
 */
final class BookingService
{
    public function __construct(
        private readonly QuoteService $quotes,
        private readonly InventoryTransaction $inventory,
        private readonly BookingInventory $bookings,
        private readonly DocumentNumbers $numbers,
        private readonly GuestService $guests,
        private readonly ActivityLogger $activity,
        private readonly HotelClock $clock,
        private readonly TaxCalculator $taxes,
        private readonly TaxRules $taxRules,
    ) {}

    /**
     * @param  array{source: string, guest_id?: int|null, guest?: array<string, mixed>|null, rooms: list<array<string, mixed>>, arrival_time?: string|null, notes?: string|null, send_confirmation?: bool}  $data
     *
     * @throws ValidationException when a room type has no room left on a night
     */
    public function createDirect(array $data, ?User $actor): Booking
    {
        $quote = $this->quotes->quote($data['rooms']);

        if (! $quote->isBookable()) {
            throw $this->unavailable($quote->errors);
        }

        [$first, $last] = $this->nightRange($quote);

        try {
            $booking = $this->inventory->run(array_column($quote->rooms, 'room_type_id'), $first, $last, 'booking_created', function () use ($data, $quote, $actor): Booking {
                $guest = ! empty($data['guest_id'])
                    ? Guest::query()->active()->findOrFail((int) $data['guest_id'])
                    : $this->guests->create((array) $data['guest'], $actor);

                $booking = new Booking(['source' => $data['source'], 'arrival_time' => $data['arrival_time'] ?? null, 'notes' => $data['notes'] ?? null]);
                $booking->forceFill([
                    'number' => $this->numbers->next('booking', $this->clock->today()->format('Y'), 'B-{period}-{n}'),
                    'status' => BookingStatus::Confirmed,
                    'guest_id' => $guest->id,
                    ...$this->summary($quote),
                    'payment_collect' => PaymentCollect::Hotel,
                    'payment_status' => PaymentStatus::Unpaid,
                    'created_by' => $actor?->id,
                ])->save();

                $policies = $this->policies($quote);

                foreach ($quote->rooms as $index => $room) {
                    $this->writeRoom($booking, $room, $quote->currency, $policies, position: $index + 1);
                }

                (new BookingGuest)->forceFill(['booking_id' => $booking->id, 'guest_id' => $guest->id, 'is_primary' => true])->save();

                $this->activity->log('booking.created', $booking, new: $this->describe($booking, $this->quotedLines($quote)), actor: $actor);

                return $booking;
            });
        } catch (NoAvailability $e) {
            throw ValidationException::withMessages(['rooms' => $e->getMessage()]);
        }

        if (($data['send_confirmation'] ?? false) && filled($booking->guest?->email)) {
            $this->sendConfirmation($booking, $actor);
        }

        return $booking;
    }

    /**
     * Change the stay of a confirmed direct booking (FR-4.7): dates, rooms, room types, rate plans
     * and guest counts. It is priced again and checked against availability with its own nights
     * counted as free. A room keeps its assigned room while that room is still free for the new
     * dates and the room type is unchanged. OTA bookings change only through the OTA (FR-4.9).
     *
     * @param  array{source?: string, rooms: list<array<string, mixed>>}  $data  rooms.*.id keeps an existing room
     *
     * @throws BookingNotChangeable
     * @throws ValidationException when a room type has no room left on a night
     */
    public function modify(Booking $booking, array $data, ?User $actor): Booking
    {
        try {
            return $this->bookings->locked($booking, function (Booking $booking) use ($data, $actor): Booking {
                $this->ensureStayChangeable($booking);

                $quote = $this->quotes->quote($data['rooms'], $booking);

                if (! $quote->isBookable()) {
                    throw $this->unavailable($quote->errors);
                }

                $current = $booking->rooms()->where('status', BookingRoomStatus::Active->value)->get()->keyBy('id');
                $before = $this->describe($booking, $this->storedLines($current));
                $held = $this->bookings->nightsHeld($booking);
                [$first, $last] = $this->nightRange($quote);
                $from = $held !== null ? $held[0]->min($first) : $first;
                $to = $held !== null ? $held[1]->max($last) : $last;
                $types = [...$this->bookings->typesHeld($booking), ...array_column($quote->rooms, 'room_type_id')];

                return $this->inventory->run($types, $from, $to, 'booking_modified', function () use ($booking, $data, $quote, $current, $before, $actor): Booking {
                    $policies = $this->policies($quote);
                    $position = (int) $booking->rooms()->reorder()->max('position');
                    $kept = [];

                    foreach ($quote->rooms as $index => $room) {
                        $existing = $current->get((int) ($data['rooms'][$index]['id'] ?? 0));

                        if ($existing !== null && ! in_array($existing->id, $kept, true)) {
                            $kept[] = $existing->id;
                            $this->rewriteRoom($booking, $existing, $room, $quote->currency, $policies);
                        } else {
                            $this->writeRoom($booking, $room, $quote->currency, $policies, position: ++$position);
                        }
                    }

                    $removed = array_values(array_diff($current->modelKeys(), $kept));
                    BookingRoom::query()->whereKey($removed)->update(['status' => BookingRoomStatus::Cancelled->value, 'updated_at' => now()]);
                    $this->bookings->releaseAssignments($removed, 'booking_modified');

                    $booking->forceFill([...$this->summary($quote), ...(isset($data['source']) ? ['source' => $data['source']] : [])])->save();

                    $after = $this->describe($booking, $this->quotedLines($quote));

                    if ($after !== $before) {
                        $this->activity->log('booking.modified', $booking, old: $before, new: $after, actor: $actor);
                    }

                    return $booking;
                });
            });
        } catch (NoAvailability $e) {
            throw ValidationException::withMessages(['rooms' => $e->getMessage()]);
        }
    }

    /**
     * The expected arrival time and notes: allowed on every booking, OTA bookings included.
     *
     * @param  array{arrival_time?: string|null, notes?: string|null}  $data
     */
    public function updateDetails(Booking $booking, array $data, ?User $actor): Booking
    {
        return $this->bookings->locked($booking, function (Booking $booking) use ($data, $actor): Booking {
            $fields = ['arrival_time', 'notes'];
            $old = $booking->only($fields);
            $booking->fill(array_intersect_key($data, array_flip($fields)));

            if ($booking->isDirty($fields)) {
                $changed = array_keys($booking->getDirty());
                $booking->save();
                $this->activity->log('booking.modified', $booking, old: array_intersect_key($old, array_flip($changed)), new: $booking->only($changed), actor: $actor);
            }

            return $booking;
        });
    }

    /**
     * @throws BookingNotChangeable
     */
    public function ensureStayChangeable(Booking $booking): void
    {
        if ($booking->isOta()) {
            throw BookingNotChangeable::because('ota_read_only');
        }

        if ($booking->status !== BookingStatus::Confirmed) {
            throw BookingNotChangeable::because('not_confirmed', ['status' => $booking->status->label()]);
        }
    }

    /**
     * Email the booking confirmation to the guest (FR-4.15), queued until the booking is saved.
     */
    public function sendConfirmation(Booking $booking, ?User $actor): void
    {
        $email = Guest::query()->whereKey($booking->guest_id)->value('email');

        if (blank($email)) {
            throw ValidationException::withMessages(['email' => __('bookings.errors.no_email')]);
        }

        Notification::route('mail', $email)->notify(new BookingConfirmation($booking->id, (int) $booking->hotel_id));
        $booking->forceFill(['confirmation_sent_at' => now()])->save();
        $this->activity->log('booking.confirmation_sent', $booking, properties: ['email' => $email], actor: $actor);
    }

    /**
     * A new booking room with its nights (FR-4.6) and the cancellation policy it was sold with.
     *
     * @param  array<string, mixed>  $room  a Quote room
     * @param  array<int, array<string, mixed>|null>  $policies  rate plan id => policy terms
     */
    public function writeRoom(Booking $booking, array $room, string $currency, array $policies, int $position): BookingRoom
    {
        $bookingRoom = new BookingRoom;
        $bookingRoom->forceFill([
            'booking_id' => $booking->id,
            'position' => $position,
            'currency' => $currency,
            'status' => BookingRoomStatus::Active,
            ...$this->roomColumns($room, $policies),
        ])->save();

        $this->writeNights($booking, $bookingRoom, $room['nights'], $currency);

        return $bookingRoom;
    }

    /**
     * An existing booking room changed in place: new values and nights; its assigned room is kept
     * when the type is unchanged and the room is free for the new dates, else released.
     *
     * @param  array<string, mixed>  $room  a Quote room
     * @param  array<int, array<string, mixed>|null>  $policies
     */
    private function rewriteRoom(Booking $booking, BookingRoom $bookingRoom, array $room, string $currency, array $policies): void
    {
        $typeChanged = $bookingRoom->room_type_id !== $room['room_type_id'];
        $bookingRoom->forceFill($this->roomColumns($room, $policies))->save();

        DB::table('booking_room_nights')->where('booking_room_id', $bookingRoom->id)->delete();
        $this->writeNights($booking, $bookingRoom, $room['nights'], $currency);

        foreach (RoomAssignment::query()->where('booking_room_id', $bookingRoom->id)->whereNull('released_at')->get() as $assignment) {
            $clash = RoomAssignment::query()
                ->where('room_id', $assignment->room_id)
                ->whereKeyNot($assignment->id)
                ->whereNull('released_at')
                ->whereRaw("stay && daterange(?::date, ?::date, '[)')", [$room['arrival'], $room['departure']])
                ->exists();

            if ($typeChanged || $clash) {
                $this->bookings->releaseAssignments([$bookingRoom->id], 'booking_modified');

                continue;
            }

            DB::update("UPDATE room_assignments SET stay = daterange(?::date, ?::date, '[)'), updated_at = ? WHERE id = ?", [$room['arrival'], $room['departure'], now(), $assignment->id]);
        }
    }

    /**
     * @param  array<string, mixed>  $room
     * @param  array<int, array<string, mixed>|null>  $policies
     * @return array<string, mixed>
     */
    private function roomColumns(array $room, array $policies): array
    {
        return [
            'room_type_id' => $room['room_type_id'],
            'rate_plan_id' => $room['rate_plan_id'],
            'arrival' => $room['arrival'],
            'departure' => $room['departure'],
            'adults' => $room['adults'],
            'children' => $room['children'],
            'infants' => $room['infants'],
            'amount' => $room['amount']->toDecimal(),
            'meta' => ['cancellation_policy' => $policies[$room['rate_plan_id']] ?? null],
        ];
    }

    /**
     * Nights with their price and the taxes they are priced with (FR-7.1): each night is taxed on
     * its own with the hotel's current room taxes, per-stay taxes on the room's first night only,
     * so the bill never changes when the tax setup changes later.
     *
     * @param  list<array{date: string, price: Money, adults: int}>  $nights
     */
    public function writeNights(Booking $booking, BookingRoom $bookingRoom, array $nights, string $currency): void
    {
        $now = now();
        $rules = $this->taxRules->forRooms();
        $persons = $bookingRoom->adults + $bookingRoom->children;
        $arrival = $bookingRoom->arrival->toDateString();

        DB::table('booking_room_nights')->insert(array_map(function (array $night) use ($booking, $bookingRoom, $currency, $now, $rules, $persons, $arrival): array {
            $taxes = $this->taxes->forLine($night['price'], $rules, $persons, $night['date'] === $arrival);

            return [
                'hotel_id' => $booking->hotel_id,
                'booking_id' => $booking->id,
                'booking_room_id' => $bookingRoom->id,
                'date' => $night['date'],
                'room_type_id' => $bookingRoom->room_type_id,
                'rate_plan_id' => $bookingRoom->rate_plan_id,
                'adults' => $night['adults'],
                'price' => $night['price']->toDecimal(),
                'tax_included' => $taxes->includedTotal()->toDecimal(),
                'tax_added' => $taxes->addedTotal()->toDecimal(),
                'taxes' => json_encode($taxes->toArray()['lines']),
                'currency' => $currency,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }, $nights));
    }

    /**
     * The cancellation policy terms of each quoted rate plan, as agreed at booking time.
     *
     * @return array<int, array<string, mixed>|null>
     */
    private function policies(Quote $quote): array
    {
        return RatePlan::query()->with('cancellationPolicy')->whereKey(array_column($quote->rooms, 'rate_plan_id'))->get()
            ->mapWithKeys(fn (RatePlan $plan): array => [$plan->id => CancellationFees::terms($plan->cancellationPolicy)])
            ->all();
    }

    /**
     * The booking-level dates, guest counts and total from a quote.
     *
     * @return array<string, mixed>
     */
    public function summary(Quote $quote): array
    {
        return [
            'arrival' => min(array_column($quote->rooms, 'arrival')),
            'departure' => max(array_column($quote->rooms, 'departure')),
            'adults' => array_sum(array_column($quote->rooms, 'adults')),
            'children' => array_sum(array_column($quote->rooms, 'children')),
            'infants' => array_sum(array_column($quote->rooms, 'infants')),
            'currency' => $quote->currency,
            'total_amount' => $quote->amount()->toDecimal(),
        ];
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable} first and last night of all rooms
     */
    public function nightRange(Quote $quote): array
    {
        return [
            CarbonImmutable::createFromFormat('!Y-m-d', min(array_column($quote->rooms, 'arrival'))),
            CarbonImmutable::createFromFormat('!Y-m-d', max(array_column($quote->rooms, 'departure')))->subDay(),
        ];
    }

    /**
     * @return list<array{room_type_id: int, rate_plan_id: int, arrival: string, departure: string, adults: int, children: int, amount: string}>
     */
    private function quotedLines(Quote $quote): array
    {
        return array_map(fn (array $room): array => [
            'room_type_id' => $room['room_type_id'],
            'rate_plan_id' => $room['rate_plan_id'],
            'arrival' => $room['arrival'],
            'departure' => $room['departure'],
            'adults' => $room['adults'],
            'children' => $room['children'],
            'amount' => $room['amount']->toDecimal(),
        ], $quote->rooms);
    }

    /**
     * @param  Collection<int, BookingRoom>  $rooms
     * @return list<array{room_type_id: int, rate_plan_id: int, arrival: string, departure: string, adults: int, children: int, amount: string}>
     */
    private function storedLines(Collection $rooms): array
    {
        return $rooms->values()->map(fn (BookingRoom $room): array => [
            'room_type_id' => (int) $room->room_type_id,
            'rate_plan_id' => (int) $room->rate_plan_id,
            'arrival' => $room->arrival->toDateString(),
            'departure' => $room->departure->toDateString(),
            'adults' => $room->adults,
            'children' => $room->children,
            'amount' => (string) $room->amount,
        ])->all();
    }

    /**
     * What the log keeps of a booking's rooms: types, plans, dates, guests and amounts.
     *
     * @param  list<array{room_type_id: int, rate_plan_id: int, arrival: string, departure: string, adults: int, children: int, amount: string}>  $lines
     * @return array<string, mixed>
     */
    public function describe(Booking $booking, array $lines): array
    {
        $types = RoomType::query()->whereKey(array_column($lines, 'room_type_id'))->pluck('code', 'id');
        $plans = RatePlan::query()->whereKey(array_column($lines, 'rate_plan_id'))->pluck('code', 'id');

        return [
            'number' => $booking->number,
            'source' => $booking->source->value,
            'arrival' => $lines === [] ? null : min(array_column($lines, 'arrival')),
            'departure' => $lines === [] ? null : max(array_column($lines, 'departure')),
            'rooms' => array_map(fn (array $line): string => sprintf(
                '%s/%s %s–%s %d+%d %s',
                $types[$line['room_type_id']] ?? '?',
                $plans[$line['rate_plan_id']] ?? '?',
                $line['arrival'],
                $line['departure'],
                $line['adults'],
                $line['children'],
                $line['amount'],
            ), $lines),
            'total_amount' => Money::sum(array_map(fn (array $line): Money => Money::of($line['amount'], $booking->currency), $lines), $booking->currency)->toDecimal(),
        ];
    }

    /**
     * @param  list<array{code: string, params: array<string, mixed>}>  $errors
     */
    public function unavailable(array $errors): ValidationException
    {
        $types = RoomType::query()->whereKey(array_map(fn (array $error): int => (int) $error['params']['room_type_id'], $errors))->pluck('name', 'id');

        return ValidationException::withMessages(['rooms' => array_map(fn (array $error): string => __('bookings.errors.no_availability', [
            'type' => $types[$error['params']['room_type_id']] ?? '',
            'dates' => implode(', ', $error['params']['dates']),
        ]), $errors)]);
    }
}
