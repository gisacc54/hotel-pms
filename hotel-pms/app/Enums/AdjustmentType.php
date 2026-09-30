<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabels;

/**
 * A price change in percent or as an amount (derived rates, occupancy prices, bulk updates).
 */
enum AdjustmentType: string
{
    use HasLabels;

    private const LABELS = 'adjustment_type';

    case Percent = 'percent';
    case Amount = 'amount';
}
