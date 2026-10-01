<?php

namespace App\Models;

use App\Enums\HousekeepingStatus;
use App\Models\Concerns\BelongsToHotel;
use App\Models\Concerns\LogsActivity;
use Database\Factories\RoomFactory;
use Illuminate\Database\Eloquent\Attributes\DateFormat;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A room (FR-2.3). Only active rooms count towards their room type's availability (rule 1).
 * Written through RoomService, which locks the room types whose availability changes.
 */
#[Fillable(['room_type_id', 'number', 'floor', 'notes', 'sort_order', 'is_active'])]
#[DateFormat('Y-m-d H:i:sP')]
class Room extends Model
{
    /** @use HasFactory<RoomFactory> */
    use BelongsToHotel, HasFactory, LogsActivity;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'room_type_id' => 'integer',
            'sort_order' => 'integer',
            'is_active' => 'boolean',
            'housekeeping_status' => HousekeepingStatus::class,
            'housekeeping_changed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<RoomType, $this>
     */
    public function roomType(): BelongsTo
    {
        return $this->belongsTo(RoomType::class);
    }

    /**
     * @return HasMany<RoomAssignment, $this>
     */
    public function assignments(): HasMany
    {
        return $this->hasMany(RoomAssignment::class);
    }

    /**
     * @return list<string>
     */
    public function activityExcluded(): array
    {
        return ['housekeeping_changed_at', 'housekeeping_changed_by'];
    }

    public function activityLabel(): string
    {
        return __('rooms.activity_label', ['number' => $this->number]);
    }
}
