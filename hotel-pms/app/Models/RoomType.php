<?php

namespace App\Models;

use App\Models\Concerns\BelongsToHotel;
use App\Models\Concerns\LogsActivity;
use Database\Factories\RoomTypeFactory;
use Illuminate\Database\Eloquent\Attributes\DateFormat;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A room type (FR-2.2). The room count comes from its active rooms and availability is always
 * calculated (rule 1), so neither is stored here. channex_room_type_id is set only by the Channex
 * mapping flow (M5), never mass-assigned.
 */
#[Fillable(['name', 'code', 'description', 'max_adults', 'max_children', 'max_infants', 'bed_setup', 'sort_order', 'is_active'])]
#[DateFormat('Y-m-d H:i:sP')]
class RoomType extends Model
{
    /** @use HasFactory<RoomTypeFactory> */
    use BelongsToHotel, HasFactory, LogsActivity;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'max_adults' => 'integer',
            'max_children' => 'integer',
            'max_infants' => 'integer',
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<Room, $this>
     */
    public function rooms(): HasMany
    {
        return $this->hasMany(Room::class);
    }

    /**
     * @return HasMany<RatePlan, $this>
     */
    public function ratePlans(): HasMany
    {
        return $this->hasMany(RatePlan::class);
    }

    public function isMappedToChannex(): bool
    {
        return $this->channex_room_type_id !== null;
    }

    public function activityLabel(): string
    {
        return "{$this->name} ({$this->code})";
    }
}
