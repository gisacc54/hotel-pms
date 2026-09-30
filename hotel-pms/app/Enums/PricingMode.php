<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabels;

/**
 * How a rate plan is priced (FR-2.6): one price per room, or a price per number of adults.
 */
enum PricingMode: string
{
    use HasLabels;

    private const LABELS = 'pricing_mode';

    case PerRoom = 'per_room';
    case PerOccupancy = 'per_occupancy';
}
