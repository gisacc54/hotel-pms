<?php

namespace App\Models;

use App\Enums\TaxBasis;
use App\Enums\TaxCalculation;
use App\Models\Concerns\BelongsToHotel;
use App\Models\Concerns\LogsActivity;
use Database\Factories\TaxFactory;
use Illuminate\Database\Eloquent\Attributes\DateFormat;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A tax or levy (FR-2.10): a percentage of each charge, or a fixed amount per night, per stay or
 * per person; either included in the price or added on top. Applied by TaxCalculator.
 */
#[Fillable(['name', 'calculation', 'rate', 'amount', 'basis', 'is_inclusive', 'applies_to_rooms', 'applies_to_extras', 'sort_order', 'is_active'])]
#[DateFormat('Y-m-d H:i:sP')]
class Tax extends Model
{
    /** @use HasFactory<TaxFactory> */
    use BelongsToHotel, HasFactory, LogsActivity;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'calculation' => TaxCalculation::class,
            'rate' => 'decimal:4',
            'amount' => 'decimal:2',
            'basis' => TaxBasis::class,
            'is_inclusive' => 'boolean',
            'applies_to_rooms' => 'boolean',
            'applies_to_extras' => 'boolean',
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function activityLabel(): string
    {
        return $this->name;
    }
}
