<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabels;

/**
 * How an extra is charged (FR-2.11).
 */
enum ExtraPricingMode: string
{
    use HasLabels;

    private const LABELS = 'extra_pricing';

    case PerStay = 'per_stay';
    case PerNight = 'per_night';
    case PerPerson = 'per_person';
    case PerPersonNight = 'per_person_night';
}
