<?php

namespace App\Services\Bookings;

use App\Enums\BookingRoomStatus;
use App\Enums\BookingStatus;
use App\Enums\DocumentType;
use App\Enums\HousekeepingStatus;
use App\Enums\Permission;
use App\Models\Booking;
use App\Models\BookingRoom;
use App\Models\Guest;
use App\Models\GuestDocument;
use App\Models\RatePlan;
use App\Models\Room;
use App\Models\RoomAssignment;
use App\Models\User;
use App\Services\Billing\FolioStatement;
use App\Services\Billing\FolioStatements;
use App\Services\Guests\GuestDocumentService;
use App\Services\Guests\GuestService;
use App\Services\Housekeeping\RoomStatusService;
use App\Services\Inventory\InventoryTransaction;
use App\Services\Inventory\NoAvailability;
use App\Support\Activity\ActivityLogger;
use App\Support\Hotel\HotelClock;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Guests' stays (FR-4.12, FR-5.2–5.5): assigning rooms (suggesting a free, clean room of the type),
 * check-in with the guest's details and ID document, check-out (early departures release the
 * remaining nights), moving rooms and extending a stay.
 *
 * Rooms are held by room_assignments segments '[first night, departure)'; the exclusion constraint
 * stops two stays (or a stay and a block) in one room (rule 8). Every change that can move
 * nights between room types runs in an InventoryTransaction, after the booking row is locked.
 */
final class StayService
{
    private const STATUS_ORDER = [HousekeepingStatus::Inspected, HousekeepingStatus::Clean, HousekeepingStatus::Dirty];

    public function __construct(
        private readonly BookingInventory $bookings,
        private readonly InventoryTransaction $inventory,
        private readonly BookingService $bookingService,
        private readonly QuoteService $quotes,
        private readonly GuestService $guests,
        private readonly GuestDocumentService $documents,
        private readonly RoomStatusService $roomStatus,
        private readonly ActivityLogger $activity,
        private readonly HotelClock $clock,
        private readonly FolioStatements $statements,
    ) {}

    /**
     * Active rooms free from $from until $until (departure, exclusive), ignoring the stays of
     * $ignoring: clean rooms first, then by type and number.
     *
     * @param  list<int>  $ignoring  booking room ids whose own assignments do not count
     * @return Collection<int, Room>
     */
    public function freeRooms(string $from, string $until, array $ignoring = []): Collection
    {
        return Room::query()
            ->with('roomType:id,name,code,sort_order')
            ->where('is_active', true)
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('room_assignments AS a')
                ->whereColumn('a.room_id', 'rooms.id')
                ->whereNull('a.released_at')
                ->whereRaw("a.stay && daterange(?::date, ?::date, '[)')", [$from, $until])
                ->when($ignoring !== [], fn ($query) => $query->where(fn ($query) => $query->whereNull('a.booking_room_id')->orWhereNotIn('a.booking_room_id', $ignoring))))
            ->get()
            ->sortBy([
                fn (Room $a, Room $b): int => array_search($a->housekeeping_status, self::STATUS_ORDER, true) <=> array_search($b->housekeeping_status, self::STATUS_ORDER, true),
                fn (Room $a, Room $b): int => [$a->roomType?->sort_order, $a->sort_order, $a->number] <=> [$b->roomType?->sort_order, $b->sort_order, $b->number],
            ])
            ->values();
    }

    /**
     * The best free room of the booked type for a booking room (clean first), if any.
     */
    public function suggest(BookingRoom $bookingRoom): ?Room
    {
        return $this->freeRooms($this->segmentStart($bookingRoom), $bookingRoom->departure->toDateString(), [$bookingRoom->id])
            ->first(fn (Room $room): bool => $room->room_type_id === $bookingRoom->room_type_id);
    }

    /**
     * Give a confirmed booking's room a physical room (or another one) before arrival. A room of
     * another type is an upgrade: its nights then count against that type (availability checked).
     *
     * @throws BookingNotChangeable
     * @throws ValidationException when the room is not free or the type has no room left
     */
    public function assign(BookingRoom $bookingRoom, Room $room, ?User $actor): void
    {
        $this->bookings->locked($bookingRoom->booking, function (Booking $booking) use ($bookingRoom, $room, $actor): void {
            if ($booking->status !== BookingStatus::Confirmed) {
                throw BookingNotChangeable::because('not_confirmed', ['status' => $booking->status->label()]);
            }

            $bookingRoom->refresh();
            $this->ensureActive($bookingRoom);
            $this->ensureFree($room, $bookingRoom->arrival->toDateString(), $bookingRoom->departure->toDateString(), $bookingRoom);
            $previous = $this->currentRooms($bookingRoom);

            $this->changeInventory($booking, [$room->room_type_id], $bookingRoom->arrival->toDateString(), $bookingRoom->departure->toDateString(), 'room_assigned', function () use ($booking, $bookingRoom, $room, $previous, $actor): void {
                $this->bookings->releaseAssignments([$bookingRoom->id], 'reassigned');
                $this->hold($bookingRoom, $room, $bookingRoom->arrival->toDateString(), $bookingRoom->departure->toDateString(), $actor);

                $this->activity->log('booking.room_assigned', $booking, properties: [
                    'room' => $room->number,
                    'previous' => $previous->pluck('number')->all() ?: null,
                    'position' => $bookingRoom->position,
                ], actor: $actor);
            });
        });
    }

    /**
     * @throws BookingNotChangeable
     */
    public function unassign(BookingRoom $bookingRoom, ?User $actor): void
    {
        $this->bookings->locked($bookingRoom->booking, function (Booking $booking) use ($bookingRoom, $actor): void {
            if ($booking->status !== BookingStatus::Confirmed) {
                throw BookingNotChangeable::because('not_confirmed', ['status' => $booking->status->label()]);
            }

            $previous = $this->currentRooms($bookingRoom);

            if ($previous->isEmpty()) {
                return;
            }

            $this->changeInventory($booking, [], $bookingRoom->arrival->toDateString(), $bookingRoom->departure->toDateString(), 'room_unassigned', function () use ($booking, $bookingRoom, $previous, $actor): void {
                $this->bookings->releaseAssignments([$bookingRoom->id], 'unassigned');
                $this->activity->log('booking.room_unassigned', $booking, properties: ['room' => $previous->pluck('number')->implode(', '), 'position' => $bookingRoom->position], actor: $actor);
            });
        });
    }

    /**
     * Check a guest in (FR-5.2, FR-5.3) on or after the arrival date: confirm the guest's details,
     * record or verify the ID document (a verified document is required), give every room a
     * physical room. A room that is not clean needs front_desk.override_room_status.
     *
     * @param  array{guest: array<string, mixed>, document?: array<string, mixed>|null, verify_document_id?: int|null, rooms?: array<int|string, int|string|null>, override?: bool}  $data  rooms: booking room id => room id
     *
     * @throws BookingNotChangeable
     * @throws ValidationException
     */
    public function checkIn(Booking $booking, array $data, User $actor): Booking
    {
        return $this->bookings->locked($booking, function (Booking $booking) use ($data, $actor): Booking {
            $this->ensureStatus($booking, BookingStatus::Confirmed);
            $today = $this->clock->today()->toDateString();

            if ($today < $booking->arrival->toDateString()) {
                throw BookingNotChangeable::because('check_in_early', ['date' => $booking->arrival->toDateString()]);
            }

            if ($today >= $booking->departure->toDateString()) {
                throw BookingNotChangeable::because('check_in_late');
            }

            $guest = $this->guests->update($booking->guest, $data['guest']);
            $document = $this->recordDocument($guest->id, $data, $actor);

            $targets = [];
            $rooms = $booking->rooms()->where('status', BookingRoomStatus::Active->value)->get();

            foreach ($rooms as $bookingRoom) {
                $chosen = $data['rooms'][$bookingRoom->id] ?? null;
                $current = $this->currentRooms($bookingRoom)->last();
                $room = $chosen !== null ? Room::query()->findOrFail((int) $chosen) : $current;

                if ($room === null) {
                    throw ValidationException::withMessages(["rooms.{$bookingRoom->id}" => __('bookings.errors.room_required')]);
                }

                if ($current?->id !== $room->id) {
                    $this->ensureFree($room, max($today, $bookingRoom->arrival->toDateString()), $bookingRoom->departure->toDateString(), $bookingRoom, "rooms.{$bookingRoom->id}");
                }

                $this->ensureReady($room, (bool) ($data['override'] ?? false), $actor, "rooms.{$bookingRoom->id}");
                $targets[] = [$bookingRoom, $room, $current?->id !== $room->id];
            }

            $this->changeInventory($booking, array_map(fn (array $target): int => $target[1]->room_type_id, $targets), $booking->arrival->toDateString(), $booking->departure->toDateString(), 'checked_in', function () use ($booking, $targets, $today, $document, $data, $actor): void {
                foreach ($targets as [$bookingRoom, $room, $changed]) {
                    if ($changed) {
                        $this->bookings->releaseAssignments([$bookingRoom->id], 'reassigned');
                        $this->hold($bookingRoom, $room, max($today, $bookingRoom->arrival->toDateString()), $bookingRoom->departure->toDateString(), $actor);
                    }
                }

                $booking->forceFill(['status' => BookingStatus::CheckedIn, 'checked_in_at' => now(), 'checked_in_by' => $actor->id])->save();

                $this->activity->log('booking.checked_in', $booking, properties: [
                    'rooms' => array_map(fn (array $target): string => $target[1]->number, $targets),
                    'document' => $document->type->value.' •••• '.$document->number_last4,
                    'override' => collect($targets)->contains(fn (array $target): bool => ! $this->isReady($target[1])) && (bool) ($data['override'] ?? false),
                ], actor: $actor);
            });

            return $booking;
        });
    }

    /**
     * Check a guest out (FR-5.4, FR-5.5). Before the departure date it is an early departure: the
     * nights from today on are released and no longer charged. A balance still owed then blocks
     * the check-out unless the user may check out with a balance and confirms it ($allowBalance).
     * The rooms become dirty.
     *
     * @throws BookingNotChangeable
     */
    public function checkOut(Booking $booking, User $actor, bool $allowBalance = false): Booking
    {
        return $this->bookings->locked($booking, function (Booking $booking) use ($actor, $allowBalance): Booking {
            $this->ensureStatus($booking, BookingStatus::CheckedIn);
            $today = $this->clock->today();
            $plannedDeparture = $booking->departure->toDateString();
            $early = $today->toDateString() < $plannedDeparture;
            $rooms = $booking->rooms()->where('status', BookingRoomStatus::Active->value)->get();
            $used = $this->usedRooms($rooms, $today->toDateString());

            $apply = function () use ($booking, $rooms, $today, $early, $plannedDeparture, $used, $actor, $allowBalance): void {
                if ($early) {
                    foreach ($rooms as $bookingRoom) {
                        $this->shorten($booking, $bookingRoom, max($today->toDateString(), $bookingRoom->arrival->addDay()->toDateString()));
                    }

                    $this->refreshSummary($booking);
                }

                $balance = Money::sum(array_map(fn (FolioStatement $statement): Money => $statement->balance(), $this->statements->forBooking($booking)), $booking->currency);

                if ($balance->isPositive()) {
                    $amount = ['amount' => $balance->format($booking->hotel->locale)];

                    if (! $actor->can(Permission::CheckOutWithBalance)) {
                        throw BookingNotChangeable::because('balance_due', $amount);
                    }

                    if (! $allowBalance) {
                        throw BookingNotChangeable::because('balance_confirm', $amount);
                    }
                }

                $booking->forceFill(['status' => BookingStatus::CheckedOut, 'checked_out_at' => now(), 'checked_out_by' => $actor->id])->save();

                foreach ($used as $room) {
                    $this->roomStatus->set($room, HousekeepingStatus::Dirty, 'check_out', $actor);
                }

                $this->activity->log('booking.checked_out', $booking, properties: [
                    'rooms' => $used->pluck('number')->all(),
                    'early_departure' => $early,
                    'planned_departure' => $plannedDeparture,
                    'balance' => $balance->isPositive() ? $balance->toDecimal() : null,
                ], actor: $actor);
            };

            if (! $early) {
                $apply();

                return $booking;
            }

            $this->changeInventory($booking, [], $today->toDateString(), $plannedDeparture, 'checked_out', $apply);

            return $booking;
        });
    }

    /**
     * Move an in-house guest to another room from today (FR-5.5), with a reason. The nights keep
     * their prices unless a rate plan of the new room's type is given: then the nights from today
     * are priced again with it. The old room becomes dirty.
     *
     * @throws BookingNotChangeable
     * @throws ValidationException
     */
    public function move(BookingRoom $bookingRoom, Room $to, string $reason, ?RatePlan $reprice, bool $override, User $actor): void
    {
        $this->bookings->locked($bookingRoom->booking, function (Booking $booking) use ($bookingRoom, $to, $reason, $reprice, $override, $actor): void {
            $this->ensureStatus($booking, BookingStatus::CheckedIn);
            $bookingRoom->refresh();
            $this->ensureActive($bookingRoom);
            $today = $this->clock->today()->toDateString();
            $from = max($today, $bookingRoom->arrival->toDateString());
            $until = $bookingRoom->departure->toDateString();
            $current = $this->currentRooms($bookingRoom)->last();

            if ($from >= $until) {
                throw BookingNotChangeable::because('stay_over');
            }

            if ($current?->id === $to->id) {
                throw ValidationException::withMessages(['room_id' => __('bookings.errors.same_room')]);
            }

            if ($reprice !== null && $reprice->room_type_id !== $to->room_type_id) {
                throw ValidationException::withMessages(['rate_plan_id' => __('bookings.errors.rate_plan')]);
            }

            $this->ensureFree($to, $from, $until, $bookingRoom);
            $this->ensureReady($to, $override, $actor, 'room_id');
            $amountBefore = (string) $bookingRoom->amount;

            $this->changeInventory($booking, [$to->room_type_id], $from, $until, 'room_moved', function () use ($booking, $bookingRoom, $to, $from, $until, $current, $reason, $reprice, $amountBefore, $actor): void {
                $this->endSegmentsFrom($bookingRoom, $from, 'room_moved');
                $this->hold($bookingRoom, $to, $from, $until, $actor);

                if ($reprice !== null) {
                    $this->repriceFrom($booking, $bookingRoom, $reprice, $from);
                }

                if ($current !== null) {
                    $this->roomStatus->set($current, HousekeepingStatus::Dirty, 'room_move', $actor);
                }

                $this->activity->log('booking.room_moved', $booking, properties: [
                    'from' => $current?->number,
                    'to' => $to->number,
                    'reason' => $reason,
                    'repriced' => $reprice !== null,
                    'amount' => [$amountBefore, (string) $bookingRoom->fresh()->amount],
                ], actor: $actor);
            });
        });
    }

    /**
     * Extend an in-house guest's stay in the same room (FR-5.5): the extra nights are priced with
     * the room's rate plan; the room must be free and the room type must have a room left.
     *
     * @throws BookingNotChangeable
     * @throws ValidationException
     */
    public function extend(BookingRoom $bookingRoom, string $departure, User $actor): void
    {
        try {
            $this->bookings->locked($bookingRoom->booking, function (Booking $booking) use ($bookingRoom, $departure, $actor): void {
                $this->ensureStatus($booking, BookingStatus::CheckedIn);
                $bookingRoom->refresh();
                $this->ensureActive($bookingRoom);
                $old = $bookingRoom->departure->toDateString();

                if ($departure <= $old) {
                    throw ValidationException::withMessages(['departure' => __('bookings.errors.extend_after', ['date' => $old])]);
                }

                $room = $this->currentRooms($bookingRoom)->last();

                if ($room !== null && $this->freeRooms($old, $departure, [$bookingRoom->id])->doesntContain('id', $room->id)) {
                    throw ValidationException::withMessages(['departure' => __('bookings.errors.room_taken', ['room' => $room->number])]);
                }

                $quote = $this->quotes->quote([[
                    'room_type_id' => $bookingRoom->room_type_id,
                    'rate_plan_id' => $bookingRoom->rate_plan_id,
                    'arrival' => $old,
                    'departure' => $departure,
                    'adults' => $bookingRoom->adults,
                    'children' => $bookingRoom->children,
                    'infants' => $bookingRoom->infants,
                ]]);
                $extra = $quote->rooms[0];

                $this->changeInventory($booking, [], $old, $departure, 'stay_extended', function () use ($booking, $bookingRoom, $room, $old, $departure, $extra, $quote, $actor): void {
                    $this->bookingService->writeNights($booking, $bookingRoom, $extra['nights'], $quote->currency);
                    $bookingRoom->forceFill([
                        'departure' => $departure,
                        'amount' => Money::of($bookingRoom->amount, $quote->currency)->plus($extra['amount'])->toDecimal(),
                    ])->save();

                    if ($room !== null) {
                        DB::update("UPDATE room_assignments SET stay = daterange(lower(stay), ?::date, '[)'), updated_at = ? WHERE booking_room_id = ? AND released_at IS NULL AND upper(stay) = ?::date", [$departure, now(), $bookingRoom->id, $old]);
                    }

                    $this->refreshSummary($booking);

                    $this->activity->log('booking.stay_extended', $booking, properties: [
                        'position' => $bookingRoom->position,
                        'room' => $room?->number,
                        'departure' => [$old, $departure],
                        'amount' => $extra['amount']->toDecimal(),
                    ], actor: $actor);
                });
            });
        } catch (NoAvailability $e) {
            throw ValidationException::withMessages(['departure' => $e->getMessage()]);
        }
    }

    /**
     * The rooms currently held for a booking room, in stay order.
     *
     * @return Collection<int, Room>
     */
    public function currentRooms(BookingRoom $bookingRoom): Collection
    {
        return Room::query()
            ->join('room_assignments AS a', 'a.room_id', '=', 'rooms.id')
            ->where('a.booking_room_id', $bookingRoom->id)
            ->whereNull('a.released_at')
            ->orderByRaw('lower(a.stay)')
            ->get(['rooms.*']);
    }

    /**
     * A booking change that can move nights between room types: the booking's current types and
     * $extraTypes are locked and checked over the nights $from … $until − 1.
     *
     * @param  list<int>  $extraTypes
     * @param  callable(): void  $change
     *
     * @throws ValidationException
     */
    private function changeInventory(Booking $booking, array $extraTypes, string $from, string $until, string $reason, callable $change): void
    {
        $first = CarbonImmutable::createFromFormat('!Y-m-d', $from);
        $last = CarbonImmutable::createFromFormat('!Y-m-d', $until)->subDay();

        try {
            $this->inventory->run([...$this->bookings->typesHeld($booking), ...$extraTypes], $first, $last->max($first), $reason, $change);
        } catch (NoAvailability $e) {
            throw ValidationException::withMessages(['room_id' => $e->getMessage()]);
        } catch (QueryException $e) {
            // The exclusion constraint (rule 8): another stay or a block took the room meanwhile.
            if ($e->getCode() === '23P01') {
                throw ValidationException::withMessages(['room_id' => __('bookings.errors.room_not_free')]);
            }

            throw $e;
        }
    }

    /**
     * Hold $room for a booking room from $from until $until (exclusive).
     */
    private function hold(BookingRoom $bookingRoom, Room $room, string $from, string $until, ?User $actor): void
    {
        if (! $room->is_active) {
            throw ValidationException::withMessages(['room_id' => __('bookings.errors.room_not_free')]);
        }

        $assignment = new RoomAssignment;
        $assignment->forceFill([
            'room_id' => $room->id,
            'kind' => 'booking',
            'booking_room_id' => $bookingRoom->id,
            'stay' => "[{$from},{$until})",
            'created_by' => $actor?->id,
        ])->save();
    }

    /**
     * End the booking room's segments on $date: segments that started before it are cut there,
     * later ones are released.
     */
    private function endSegmentsFrom(BookingRoom $bookingRoom, string $date, string $reason): void
    {
        DB::update("UPDATE room_assignments SET stay = daterange(lower(stay), ?::date, '[)'), updated_at = ? WHERE booking_room_id = ? AND released_at IS NULL AND lower(stay) < ?::date AND upper(stay) > ?::date", [$date, now(), $bookingRoom->id, $date, $date]);
        RoomAssignment::query()->where('booking_room_id', $bookingRoom->id)->whereNull('released_at')->whereRaw('lower(stay) >= ?::date', [$date])
            ->update(['released_at' => now(), 'release_reason' => $reason, 'updated_at' => now()]);
    }

    /**
     * An early departure: the booking room ends on $departure; later nights are no longer sold.
     */
    private function shorten(Booking $booking, BookingRoom $bookingRoom, string $departure): void
    {
        if ($bookingRoom->departure->toDateString() <= $departure) {
            return;
        }

        DB::table('booking_room_nights')->where('booking_room_id', $bookingRoom->id)->where('date', '>=', $departure)->delete();
        $this->endSegmentsFrom($bookingRoom, $departure, 'early_departure');

        $bookingRoom->forceFill([
            'departure' => $departure,
            'amount' => $this->nightsTotal($bookingRoom, $booking->currency),
        ])->save();
    }

    /**
     * Price the nights from $from again with $plan (of the new room's type).
     */
    private function repriceFrom(Booking $booking, BookingRoom $bookingRoom, RatePlan $plan, string $from): void
    {
        $quote = $this->quotes->quote([[
            'room_type_id' => $plan->room_type_id,
            'rate_plan_id' => $plan->id,
            'arrival' => $from,
            'departure' => $bookingRoom->departure->toDateString(),
            'adults' => $bookingRoom->adults,
            'children' => $bookingRoom->children,
            'infants' => $bookingRoom->infants,
        ]]);

        DB::table('booking_room_nights')->where('booking_room_id', $bookingRoom->id)->where('date', '>=', $from)->delete();
        $bookingRoom->forceFill(['room_type_id' => $plan->room_type_id, 'rate_plan_id' => $plan->id]);
        $this->bookingService->writeNights($booking, $bookingRoom, $quote->rooms[0]['nights'], $quote->currency);
        $bookingRoom->forceFill(['amount' => $this->nightsTotal($bookingRoom, $booking->currency)])->save();
        $this->refreshSummary($booking);
    }

    private function nightsTotal(BookingRoom $bookingRoom, string $currency): string
    {
        return Money::sum(
            DB::table('booking_room_nights')->where('booking_room_id', $bookingRoom->id)->pluck('price')->map(fn ($price): Money => Money::of((string) $price, $currency))->all(),
            $currency,
        )->toDecimal();
    }

    /**
     * The booking's dates and total from its active rooms.
     */
    private function refreshSummary(Booking $booking): void
    {
        $rooms = $booking->rooms()->where('status', BookingRoomStatus::Active->value)->get();

        $booking->forceFill([
            'arrival' => $rooms->min(fn (BookingRoom $room): string => $room->arrival->toDateString()),
            'departure' => $rooms->max(fn (BookingRoom $room): string => $room->departure->toDateString()),
            'total_amount' => Money::sum($rooms->map(fn (BookingRoom $room): Money => Money::of($room->amount, $booking->currency))->all(), $booking->currency)->toDecimal(),
        ])->save();
    }

    /**
     * The rooms the guests occupy at check-out: each booking room's segment that started last on
     * or before today.
     *
     * @param  Collection<int, BookingRoom>  $rooms
     * @return Collection<int, Room>
     */
    private function usedRooms(Collection $rooms, string $today): Collection
    {
        return $rooms->map(fn (BookingRoom $bookingRoom): ?Room => Room::query()
            ->join('room_assignments AS a', 'a.room_id', '=', 'rooms.id')
            ->where('a.booking_room_id', $bookingRoom->id)
            ->whereNull('a.released_at')
            ->whereRaw('lower(a.stay) <= ?::date', [$today])
            ->orderByRaw('lower(a.stay) DESC')
            ->first(['rooms.*']))
            ->filter()
            ->unique('id')
            ->values();
    }

    /**
     * Record the check-in ID document, or verify an existing one; a verified document is required.
     *
     * @param  array<string, mixed>  $data
     */
    private function recordDocument(int $guestId, array $data, User $actor): GuestDocument
    {
        if (! empty($data['document'])) {
            $document = $data['document'];

            $recorded = $this->documents->add(
                $this->guestOf($guestId),
                DocumentType::from($document['type']),
                $document['number'],
                $document['issuing_country'] ?? null,
                $document['expiry_date'] ?? null,
                (bool) ($document['verified'] ?? false),
                $actor,
            );
        } elseif (! empty($data['verify_document_id'])) {
            $recorded = GuestDocument::query()->where('guest_id', $guestId)->findOrFail((int) $data['verify_document_id']);
            $recorded = $this->documents->verify($recorded, $actor);
        } else {
            $recorded = null;
        }

        if ($recorded === null || $recorded->verified_at === null) {
            throw ValidationException::withMessages(['document' => __('bookings.errors.id_required')]);
        }

        return $recorded;
    }

    private function guestOf(int $guestId): Guest
    {
        return Guest::query()->findOrFail($guestId);
    }

    /**
     * @throws ValidationException when another stay or a block holds the room on one of the nights
     */
    private function ensureFree(Room $room, string $from, string $until, BookingRoom $bookingRoom, string $field = 'room_id'): void
    {
        if (! $room->is_active || $this->freeRooms($from, $until, [$bookingRoom->id])->doesntContain('id', $room->id)) {
            throw ValidationException::withMessages([$field => __('bookings.errors.room_taken', ['room' => $room->number])]);
        }
    }

    private function isReady(Room $room): bool
    {
        return in_array($room->housekeeping_status, [HousekeepingStatus::Clean, HousekeepingStatus::Inspected], true);
    }

    /**
     * A room that is not clean needs a manager's override (front_desk.override_room_status).
     */
    private function ensureReady(Room $room, bool $override, User $actor, string $field): void
    {
        if ($this->isReady($room)) {
            return;
        }

        if (! $override || ! $actor->can(Permission::OverrideRoomStatus)) {
            throw ValidationException::withMessages([$field => __('bookings.errors.room_not_ready', ['room' => $room->number, 'status' => $room->housekeeping_status->label()])]);
        }
    }

    /**
     * @throws BookingNotChangeable
     */
    private function ensureStatus(Booking $booking, BookingStatus $status): void
    {
        if ($booking->status !== $status) {
            throw BookingNotChangeable::because('not_confirmed', ['status' => $booking->status->label()]);
        }
    }

    private function ensureActive(BookingRoom $bookingRoom): void
    {
        if ($bookingRoom->status !== BookingRoomStatus::Active) {
            throw BookingNotChangeable::because('room_cancelled');
        }
    }

    /**
     * Where a new segment for this booking room starts: its arrival, or today for a stay in progress.
     */
    private function segmentStart(BookingRoom $bookingRoom): string
    {
        return max($this->clock->today()->toDateString(), $bookingRoom->arrival->toDateString());
    }
}
