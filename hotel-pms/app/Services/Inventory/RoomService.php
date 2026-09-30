<?php

namespace App\Services\Inventory;

use App\Models\Room;
use App\Models\RoomAssignment;
use App\Support\Activity\ActivityLogger;
use App\Support\Hotel\HotelClock;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Rooms (FR-2.3). Adding, retyping, activating or deactivating a room changes its room type's
 * availability, so those writes go through InventoryTransaction over the whole horizon; other
 * edits (floor, notes) are plain saves. Every write is logged (LogsActivity).
 */
final class RoomService
{
    /**
     * The most rooms one "add a range" request creates.
     */
    public const MAX_RANGE = 200;

    public function __construct(
        private readonly InventoryTransaction $inventory,
        private readonly HotelClock $clock,
        private readonly ActivityLogger $activity,
    ) {}

    /**
     * @param  array{room_type_id: int, number: string, floor?: ?string, notes?: ?string, sort_order?: int, is_active?: bool}  $attributes
     *
     * @throws ValidationException
     */
    public function create(array $attributes): Room
    {
        return $this->guardNumbers(fn (): Room => $this->inventory->run(
            [(int) $attributes['room_type_id']], $this->clock->today(), $this->clock->horizonEnd(), 'room_created',
            fn (): Room => Room::query()->create($attributes),
        ));
    }

    /**
     * Rooms numbered $first…$last (e.g. 101–120), with an optional prefix such as "A-".
     *
     * @param  array{room_type_id: int, floor?: ?string, notes?: ?string, is_active?: bool}  $shared
     * @return Collection<int, Room>
     *
     * @throws ValidationException
     */
    public function createRange(int $first, int $last, string $prefix, array $shared): Collection
    {
        if ($last < $first) {
            throw ValidationException::withMessages(['last_number' => __('rooms.errors.range_order')]);
        }

        if ($last - $first + 1 > self::MAX_RANGE) {
            throw ValidationException::withMessages(['last_number' => __('rooms.errors.range_too_long', ['max' => self::MAX_RANGE])]);
        }

        $numbers = array_map(fn (int $number): string => $prefix.$number, range($first, $last));
        $this->assertNumbersFree($numbers, 'first_number');

        return $this->guardNumbers(fn (): Collection => $this->inventory->run(
            [(int) $shared['room_type_id']], $this->clock->today(), $this->clock->horizonEnd(), 'rooms_created',
            fn (): Collection => collect($numbers)->values()->map(fn (string $number, int $index): Room => Room::query()->create([
                ...$shared,
                'number' => $number,
                'sort_order' => $index,
            ])),
        ));
    }

    /**
     * @param  array<string, mixed>  $attributes
     *
     * @throws ValidationException|NoAvailability
     */
    public function update(Room $room, array $attributes): Room
    {
        $room->fill($attributes);

        if (! $room->isDirty(['room_type_id', 'is_active'])) {
            return $this->guardNumbers(fn (): Room => DB::transaction(fn (): Room => tap($room)->save()));
        }

        $typeIds = [(int) $room->getOriginal('room_type_id'), (int) $room->room_type_id];

        return $this->guardNumbers(fn (): Room => $this->inventory->run(
            $typeIds, $this->clock->today(), $this->clock->horizonEnd(), 'room_updated',
            fn (): Room => tap($room)->save(),
        ));
    }

    /**
     * A room that was ever blocked (or, from M3, stayed in) is kept for history: deactivate it.
     */
    public function deleteBlockedReason(Room $room): ?string
    {
        return RoomAssignment::query()->where('room_id', $room->id)->exists() ? __('rooms.errors.used') : null;
    }

    /**
     * @throws ValidationException
     */
    public function delete(Room $room): void
    {
        if ($reason = $this->deleteBlockedReason($room)) {
            throw ValidationException::withMessages(['room' => $reason]);
        }

        $this->inventory->run([$room->room_type_id], $this->clock->today(), $this->clock->horizonEnd(), 'room_deleted', fn () => $room->delete());
    }

    /**
     * @param  list<string>  $numbers
     *
     * @throws ValidationException
     */
    private function assertNumbersFree(array $numbers, string $field): void
    {
        $taken = Room::query()->whereIn('number', $numbers)->orderBy('number')->pluck('number');

        if ($taken->isNotEmpty()) {
            throw ValidationException::withMessages([$field => __('rooms.errors.numbers_taken', ['numbers' => Str::limit($taken->implode(', '), 200)])]);
        }
    }

    /**
     * Turns a unique violation from a concurrent save into the form's validation error.
     *
     * @template TResult
     *
     * @param  callable(): TResult  $write
     * @return TResult
     */
    private function guardNumbers(callable $write): mixed
    {
        try {
            return $write();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['number' => __('validation.unique', ['attribute' => __('validation.attributes.number')])]);
        }
    }
}
