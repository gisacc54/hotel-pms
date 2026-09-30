<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabels;

/**
 * What a fixed tax or levy is charged for (FR-2.10); percentage taxes apply to each charge.
 */
enum TaxBasis: string
{
    use HasLabels;

    private const LABELS = 'tax_basis';

    case PerNight = 'per_night';
    case PerStay = 'per_stay';
    case PerPersonNight = 'per_person_night';
    case PerPersonStay = 'per_person_stay';
}
