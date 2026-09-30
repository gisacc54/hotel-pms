<?php

namespace App\Models;

use App\Models\Concerns\BelongsToHotel;
use App\Models\Concerns\LogsActivity;
use Database\Factories\RateSeasonFactory;
use Illuminate\Database\Eloquent\Attributes\DateFormat;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A season (FR-2.5): a named range of nights, first to last inclusive, with its own price per
 * rate plan. Active seasons never overlap (database exclusion constraint).
 */
#[Fillable(['name', 'first_night', 'last_night', 'is_active'])]
#[DateFormat('Y-m-d H:i:sP')]
class RateSeason extends Model
{
    /** @use HasFactory<RateSeasonFactory> */
    use BelongsToHotel, HasFactory, LogsActivity;

    /**
     * The generated `nights` daterange column is database-only.
     *
     * @var list<string>
     */
    protected $hidden = ['nights'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'first_night' => 'date:Y-m-d',
            'last_night' => 'date:Y-m-d',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<RateSeasonPrice, $this>
     */
    public function prices(): HasMany
    {
        return $this->hasMany(RateSeasonPrice::class);
    }

    public function activityLabel(): string
    {
        return "{$this->name} ({$this->first_night?->toDateString()} – {$this->last_night?->toDateString()})";
    }
}
