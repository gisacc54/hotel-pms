<?php

namespace App\Models;

use App\Enums\AdjustmentType;
use App\Enums\MealPlan;
use App\Enums\PricingMode;
use App\Models\Concerns\BelongsToHotel;
use App\Models\Concerns\LogsActivity;
use App\Support\Money\Adjustment;
use Brick\Math\BigDecimal;
use Database\Factories\RatePlanFactory;
use Illuminate\Database\Eloquent\Attributes\DateFormat;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A rate plan (FR-2.4): one room type, one meal plan and cancellation policy, and either its own
 * prices (base + optional weekend price, seasons, daily overrides) or a derivation from another
 * plan of the same room type (FR-2.7). Prices are resolved by RateResolver only. room_type_id
 * and channex_rate_plan_id are set by RatePlanService, never mass-assigned by a form.
 */
#[Fillable([
    'name', 'code', 'meal_plan', 'cancellation_policy_id', 'pricing_mode', 'base_price', 'weekend_price',
    'derived_adjust_type', 'derived_adjust_value', 'inherits_restrictions', 'default_min_stay', 'default_max_stay',
    'default_closed_to_arrival', 'default_closed_to_departure', 'default_stop_sell', 'sell_on_channels',
    'sort_order', 'is_active',
])]
#[DateFormat('Y-m-d H:i:sP')]
class RatePlan extends Model
{
    /** @use HasFactory<RatePlanFactory> */
    use BelongsToHotel, HasFactory, LogsActivity;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'room_type_id' => 'integer',
            'parent_rate_plan_id' => 'integer',
            'cancellation_policy_id' => 'integer',
            'meal_plan' => MealPlan::class,
            'pricing_mode' => PricingMode::class,
            'base_price' => 'decimal:2',
            'weekend_price' => 'decimal:2',
            'derived_adjust_type' => AdjustmentType::class,
            'derived_adjust_value' => 'decimal:4',
            'inherits_restrictions' => 'boolean',
            'default_min_stay' => 'integer',
            'default_max_stay' => 'integer',
            'default_closed_to_arrival' => 'boolean',
            'default_closed_to_departure' => 'boolean',
            'default_stop_sell' => 'boolean',
            'sell_on_channels' => 'boolean',
            'sort_order' => 'integer',
            'is_active' => 'boolean',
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
     * @return BelongsTo<RatePlan, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_rate_plan_id');
    }

    /**
     * @return HasMany<RatePlan, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_rate_plan_id');
    }

    /**
     * @return BelongsTo<CancellationPolicy, $this>
     */
    public function cancellationPolicy(): BelongsTo
    {
        return $this->belongsTo(CancellationPolicy::class);
    }

    /**
     * @return HasMany<RatePlanOccupancyOption, $this>
     */
    public function occupancyOptions(): HasMany
    {
        return $this->hasMany(RatePlanOccupancyOption::class)->orderBy('adults');
    }

    /**
     * @return HasMany<RateSeasonPrice, $this>
     */
    public function seasonPrices(): HasMany
    {
        return $this->hasMany(RateSeasonPrice::class);
    }

    /**
     * @return HasMany<DailyRate, $this>
     */
    public function dailyRates(): HasMany
    {
        return $this->hasMany(DailyRate::class);
    }

    public function isDerived(): bool
    {
        return $this->parent_rate_plan_id !== null;
    }

    public function derivation(): ?Adjustment
    {
        return $this->isDerived() ? new Adjustment($this->derived_adjust_type, BigDecimal::of($this->derived_adjust_value)) : null;
    }

    public function isMappedToChannex(): bool
    {
        return $this->channex_rate_plan_id !== null;
    }

    public function activityLabel(): string
    {
        return "{$this->name} ({$this->loadMissing('roomType')->roomType?->code})";
    }
}
