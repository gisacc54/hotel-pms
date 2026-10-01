<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabels;

/**
 * A room's housekeeping status (FR-8.1); "out of order" is shown for rooms blocked today.
 */
enum HousekeepingStatus: string
{
    use HasLabels;

    private const LABELS = 'room_status';

    case Clean = 'clean';
    case Dirty = 'dirty';
    case Inspected = 'inspected';
}
