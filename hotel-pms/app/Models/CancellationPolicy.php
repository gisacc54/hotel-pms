<?php

namespace App\Models;

use App\Enums\CancellationFeeType;
use App\Models\Concerns\BelongsToHotel;
use App\Models\Concerns\LogsActivity;
use Database\Factories\CancellationPolicyFactory;
use Illuminate\Database\Eloquent\Attributes\DateFormat;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A cancellation policy (FR-2.9): free until N days before arrival (null = non-refundable), then
 * a fee. Rate plans refer to it; OTAs keep their own copy of the policy (set up on each OTA).
 */
#[Fillable(['name', 'description', 'free_until_days_before', 'fee_type', 'fee_percent', 'fee_amount', 'sort_order', 'is_active'])]
#[DateFormat('Y-m-d H:i:sP')]
class CancellationPolicy extends Model
{
    /** @use HasFactory<CancellationPolicyFactory> */
    use BelongsToHotel, HasFactory, LogsActivity;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'free_until_days_before' => 'integer',
            'fee_type' => CancellationFeeType::class,
            'fee_percent' => 'decimal:4',
            'fee_amount' => 'decimal:2',
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<RatePlan, $this>
     */
    public function ratePlans(): HasMany
    {
        return $this->hasMany(RatePlan::class);
    }

    public function isRefundable(): bool
    {
        return $this->free_until_days_before !== null;
    }

    public function activityLabel(): string
    {
        return $this->name;
    }
}
