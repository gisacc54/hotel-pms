<?php

namespace App\Models;

use App\Models\Concerns\BelongsToHotel;
use Illuminate\Database\Eloquent\Attributes\DateFormat;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A rate plan's price in a season (FR-2.5), with an optional weekend price. Changes are logged
 * by SeasonService with the season.
 */
#[Fillable(['rate_plan_id', 'price', 'weekend_price'])]
#[DateFormat('Y-m-d H:i:sP')]
class RateSeasonPrice extends Model
{
    use BelongsToHotel;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'rate_season_id' => 'integer',
            'rate_plan_id' => 'integer',
            'price' => 'decimal:2',
            'weekend_price' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<RateSeason, $this>
     */
    public function season(): BelongsTo
    {
        return $this->belongsTo(RateSeason::class, 'rate_season_id');
    }

    /**
     * @return BelongsTo<RatePlan, $this>
     */
    public function ratePlan(): BelongsTo
    {
        return $this->belongsTo(RatePlan::class);
    }
}
