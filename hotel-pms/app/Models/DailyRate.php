<?php

namespace App\Models;

use App\Models\Concerns\BelongsToHotel;
use Illuminate\Database\Eloquent\Attributes\DateFormat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A rate plan's exceptions for one night (FR-2.8, FR-3.3): null values follow the plan's rules.
 * Written only by RateEditor, which logs each save as a whole.
 */
#[DateFormat('Y-m-d H:i:sP')]
class DailyRate extends Model
{
    use BelongsToHotel;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'rate_plan_id' => 'integer',
            'date' => 'date:Y-m-d',
            'price' => 'decimal:2',
            'min_stay' => 'integer',
            'max_stay' => 'integer',
            'closed_to_arrival' => 'boolean',
            'closed_to_departure' => 'boolean',
            'stop_sell' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<RatePlan, $this>
     */
    public function ratePlan(): BelongsTo
    {
        return $this->belongsTo(RatePlan::class);
    }
}
