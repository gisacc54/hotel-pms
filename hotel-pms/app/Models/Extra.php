<?php

namespace App\Models;

use App\Enums\ExtraPricingMode;
use App\Models\Concerns\BelongsToHotel;
use App\Models\Concerns\LogsActivity;
use Database\Factories\ExtraFactory;
use Illuminate\Database\Eloquent\Attributes\DateFormat;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * An extra that can be charged to a booking (FR-2.11), e.g. breakfast per person per night.
 * Charged to folios from Milestone 4.
 */
#[Fillable(['name', 'description', 'price', 'pricing_mode', 'sort_order', 'is_active'])]
#[DateFormat('Y-m-d H:i:sP')]
class Extra extends Model
{
    /** @use HasFactory<ExtraFactory> */
    use BelongsToHotel, HasFactory, LogsActivity;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'pricing_mode' => ExtraPricingMode::class,
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function activityLabel(): string
    {
        return $this->name;
    }
}
