<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabels;

/**
 * A row of an OTA booking's payout ledger (FR-7.14): money the OTA paid the hotel, or a
 * correction that cancels it.
 */
enum OtaPayoutKind: string
{
    use HasLabels;

    private const LABELS = 'ota_payout_kind';

    case Payout = 'payout';
    case Reversal = 'reversal';
}
