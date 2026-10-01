<?php

namespace App\Models;

use App\Enums\AssignmentKind;
use App\Models\Concerns\BelongsToHotel;
use Illuminate\Database\Eloquent\Attributes\DateFormat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A room held for a range of nights (rule 8): by a maintenance block now, by a guest stay from
 * M3. `stay` is a Postgres daterange '[first night, day after the last night)'; an exclusion
 * constraint stops overlapping active rows in one room. Logged through its block or booking.
 */
#[DateFormat('Y-m-d H:i:sP')]
class RoomAssignment extends Model
{
    use BelongsToHotel;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => AssignmentKind::class,
            'room_id' => 'integer',
            'room_block_id' => 'integer',
            'booking_room_id' => 'integer',
            'released_at' => 'datetime',
        ];
    }

    /**
     * The stay as [first night, departure date] (the daterange's inclusive start and exclusive end).
     *
     * @return array{0: string, 1: string}
     */
    public function bounds(): array
    {
        preg_match('/^[\[(](\d{4}-\d{2}-\d{2}),(\d{4}-\d{2}-\d{2})[\])]$/', (string) $this->stay, $matches);

        return [$matches[1] ?? '', $matches[2] ?? ''];
    }

    /**
     * @return BelongsTo<Room, $this>
     */
    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    /**
     * @return BelongsTo<BookingRoom, $this>
     */
    public function bookingRoom(): BelongsTo
    {
        return $this->belongsTo(BookingRoom::class);
    }

    /**
     * @return BelongsTo<RoomBlock, $this>
     */
    public function block(): BelongsTo
    {
        return $this->belongsTo(RoomBlock::class, 'room_block_id');
    }
}
