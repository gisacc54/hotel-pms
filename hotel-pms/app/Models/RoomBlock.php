<?php

namespace App\Models;

use App\Models\Concerns\BelongsToHotel;
use Illuminate\Database\Eloquent\Attributes\DateFormat;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Rooms taken out of sale for maintenance (FR-3.5): one block, one or more rooms (one
 * room_assignments row each), first to last night inclusive. Released, never deleted.
 * RoomBlockService logs creation and release with the room numbers.
 */
#[Fillable(['reason', 'notes', 'first_night', 'last_night'])]
#[DateFormat('Y-m-d H:i:sP')]
class RoomBlock extends Model
{
    use BelongsToHotel;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'first_night' => 'date:Y-m-d',
            'last_night' => 'date:Y-m-d',
            'released_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<RoomAssignment, $this>
     */
    public function assignments(): HasMany
    {
        return $this->hasMany(RoomAssignment::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function releaser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'released_by');
    }

    public function isReleased(): bool
    {
        return $this->released_at !== null;
    }

    public function activityLabel(): string
    {
        return __('room_blocks.activity_label', [
            'reason' => $this->reason,
            'from' => $this->first_night?->toDateString(),
            'to' => $this->last_night?->toDateString(),
        ]);
    }
}
