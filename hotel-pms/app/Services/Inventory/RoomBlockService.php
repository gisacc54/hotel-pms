<?php

namespace App\Services\Inventory;

use App\Enums\AssignmentKind;
use App\Models\Room;
use App\Models\RoomAssignment;
use App\Models\RoomBlock;
use App\Models\User;
use App\Support\Activity\ActivityLogger;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;

/**
 * Room blocks for maintenance (FR-3.5): take rooms out of sale for a range of nights, which
 * lowers availability (rule 1). Runs through InventoryTransaction; overlaps are refused with the
 * room numbers, and the exclusion constraint on room_assignments is the backstop. Blocks are
 * released, never deleted, so the history stays.
 */
final class RoomBlockService
{
    public function __construct(
        private readonly InventoryTransaction $inventory,
        private readonly ActivityLogger $activity,
    ) {}

    /**
     * @param  list<int>  $roomIds
     *
     * @throws ValidationException|NoAvailability
     */
    public function block(array $roomIds, CarbonImmutable $firstNight, CarbonImmutable $lastNight, string $reason, ?string $notes, ?User $actor): RoomBlock
    {
        $rooms = Room::query()->whereKey($roomIds)->orderBy('number')->get();

        if ($rooms->count() !== count(array_unique($roomIds))) {
            throw ValidationException::withMessages(['room_ids' => __('validation.exists', ['attribute' => __('validation.attributes.room_ids')])]);
        }

        if ($rooms->contains(fn (Room $room): bool => ! $room->is_active)) {
            throw ValidationException::withMessages(['room_ids' => __('room_blocks.errors.rooms_inactive')]);
        }

        $stay = '['.$firstNight->toDateString().','.$lastNight->addDay()->toDateString().')';
        $busy = RoomAssignment::query()
            ->whereIn('room_id', $rooms->modelKeys())
            ->whereNull('released_at')
            ->whereRaw('stay && ?::daterange', [$stay])
            ->pluck('room_id');

        if ($busy->isNotEmpty()) {
            $numbers = $rooms->whereIn('id', $busy->all())->pluck('number')->implode(', ');

            throw ValidationException::withMessages(['room_ids' => __('room_blocks.errors.overlap', ['rooms' => $numbers])]);
        }

        try {
            return $this->inventory->run(
                $rooms->pluck('room_type_id')->all(), $firstNight, $lastNight, 'room_blocked',
                function () use ($rooms, $firstNight, $lastNight, $reason, $notes, $actor, $stay): RoomBlock {
                    $block = new RoomBlock(['reason' => $reason, 'notes' => $notes, 'first_night' => $firstNight, 'last_night' => $lastNight]);
                    $block->forceFill(['created_by' => $actor?->id])->save();

                    foreach ($rooms as $room) {
                        (new RoomAssignment)->forceFill([
                            'room_id' => $room->id,
                            'kind' => AssignmentKind::Block,
                            'room_block_id' => $block->id,
                            'stay' => $stay,
                            'created_by' => $actor?->id,
                        ])->save();
                    }

                    $this->activity->log('room_block.created', $block, new: [
                        'reason' => $reason,
                        'first_night' => $firstNight->toDateString(),
                        'last_night' => $lastNight->toDateString(),
                        'rooms' => $rooms->pluck('number')->all(),
                    ], actor: $actor);

                    return $block;
                },
            );
        } catch (QueryException $e) {
            if ($e->getCode() === '23P01') {
                throw ValidationException::withMessages(['room_ids' => __('room_blocks.errors.overlap_generic')]);
            }

            throw $e;
        }
    }

    /**
     * @throws ValidationException
     */
    public function release(RoomBlock $block, ?string $reason, ?User $actor): RoomBlock
    {
        if ($block->isReleased()) {
            throw ValidationException::withMessages(['block' => __('room_blocks.errors.already_released')]);
        }

        $typeIds = Room::query()
            ->whereIn('id', RoomAssignment::query()->where('room_block_id', $block->id)->select('room_id'))
            ->pluck('room_type_id')
            ->all();

        return $this->inventory->run(
            $typeIds, $block->first_night->toImmutable(), $block->last_night->toImmutable(), 'room_block_released',
            function () use ($block, $reason, $actor): RoomBlock {
                $now = now();

                $block->forceFill(['released_at' => $now, 'released_by' => $actor?->id, 'release_reason' => $reason])->save();
                RoomAssignment::query()->where('room_block_id', $block->id)->whereNull('released_at')
                    ->update(['released_at' => $now, 'release_reason' => $reason, 'updated_at' => $now]);

                $this->activity->log('room_block.released', $block, properties: array_filter(['reason' => $reason]), actor: $actor);

                return $block;
            },
        );
    }
}
