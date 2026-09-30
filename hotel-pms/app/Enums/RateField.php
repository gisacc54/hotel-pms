<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabels;

/**
 * A value that can be set per rate plan per date (FR-2.8, FR-3.3).
 */
enum RateField: string
{
    use HasLabels;

    private const LABELS = 'rate_field';

    case Price = 'price';
    case MinStay = 'min_stay';
    case MaxStay = 'max_stay';
    case ClosedToArrival = 'closed_to_arrival';
    case ClosedToDeparture = 'closed_to_departure';
    case StopSell = 'stop_sell';
}
