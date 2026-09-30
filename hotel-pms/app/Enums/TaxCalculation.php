<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabels;

/**
 * A tax or levy is a percentage of the price or a fixed amount (FR-2.10).
 */
enum TaxCalculation: string
{
    use HasLabels;

    private const LABELS = 'tax_calculation';

    case Percent = 'percent';
    case Fixed = 'fixed';
}
