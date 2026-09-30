<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabels;

/**
 * What a bulk update line does to each selected date (FR-3.4).
 */
enum BulkOperation: string
{
    use HasLabels;

    private const LABELS = 'bulk_operation';

    case Set = 'set';
    case IncreasePercent = 'increase_percent';
    case DecreasePercent = 'decrease_percent';
    case IncreaseAmount = 'increase_amount';
    case DecreaseAmount = 'decrease_amount';
    case Clear = 'clear';
}
