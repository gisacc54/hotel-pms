<?php

namespace App\Models;

use App\Enums\AdjustmentType;
use App\Models\Concerns\BelongsToHotel;
use App\Support\Money\Adjustment;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Attributes\DateFormat;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The price for a number of adults in a per-occupancy rate plan (FR-2.6): the primary
 * occupancy gets the plan's price, the others a ± percent or amount from it. Changes are logged
 * by RatePlanService with the plan.
 */
#[Fillable(['adults', 'is_primary', 'adjust_type', 'adjust_value'])]
#[DateFormat('Y-m-d H:i:sP')]
class RatePlanOccupancyOption extends Model
{
    use BelongsToHotel;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'rate_plan_id' => 'integer',
            'adults' => 'integer',
            'is_primary' => 'boolean',
            'adjust_type' => AdjustmentType::class,
            'adjust_value' => 'decimal:4',
        ];
    }

    /**
     * @return BelongsTo<RatePlan, $this>
     */
    public function ratePlan(): BelongsTo
    {
        return $this->belongsTo(RatePlan::class);
    }

    public function adjustment(): ?Adjustment
    {
        return $this->adjust_type !== null ? new Adjustment($this->adjust_type, BigDecimal::of($this->adjust_value)) : null;
    }
}
