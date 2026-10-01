<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabels;

/**
 * Who collects the guest's payment (PRD §12.4): the hotel, or the OTA (prepaid). Channex null means the hotel.
 */
enum PaymentCollect: string
{
    use HasLabels;

    private const LABELS = 'payment_collect';

    case Hotel = 'hotel';
    case Ota = 'ota';
}
