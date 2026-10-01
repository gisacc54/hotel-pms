<?php

namespace App\Services\Housekeeping;

use App\Enums\HousekeepingStatus;
use App\Models\Room;
use App\Models\User;
use App\Support\Activity\ActivityLogger;

/**
 * A room's housekeeping status (FR-8.1): set dirty when a guest leaves or moves out, clean or
 * inspected by housekeeping or the front desk. Each change is logged with its reason.
 */
final class RoomStatusService
{
    public function __construct(private readonly ActivityLogger $activity) {}

    /**
     * @param  string  $reason  e.g. check_out, room_move, cleaned
     */
    public function set(Room $room, HousekeepingStatus $status, string $reason, ?User $actor): void
    {
        $from = $room->housekeeping_status;

        if ($from === $status) {
            return;
        }

        Room::query()->whereKey($room->id)->update([
            'housekeeping_status' => $status->value,
            'housekeeping_changed_at' => now(),
            'housekeeping_changed_by' => $actor?->id,
            'updated_at' => now(),
        ]);
        $room->forceFill(['housekeeping_status' => $status])->syncOriginalAttribute('housekeeping_status');

        $this->activity->log('room_status.changed', $room, old: ['status' => $from?->value], new: ['status' => $status->value], properties: ['reason' => $reason], actor: $actor);
    }
}
