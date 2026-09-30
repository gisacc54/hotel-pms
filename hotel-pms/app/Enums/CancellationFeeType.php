<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabels;

/**
 * The fee once the free cancellation period is over (FR-2.9).
 */
enum CancellationFeeType: string
{
    use HasLabels;

    private const LABELS = 'cancellation_fee';

    case FirstNight = 'first_night';
    case Percent = 'percent';
    case Fixed = 'fixed';
}
