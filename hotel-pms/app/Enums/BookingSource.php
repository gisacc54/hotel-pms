<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabels;

/**
 * Where a booking came from (FR-4.1): the front desk's channels, or an OTA through Channex (M5).
 */
enum BookingSource: string
{
    use HasLabels;

    private const LABELS = 'booking_source';

    case WalkIn = 'walk_in';
    case Phone = 'phone';
    case Email = 'email';
    case Whatsapp = 'whatsapp';
    case Ota = 'ota';
}
