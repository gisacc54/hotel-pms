<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabels;

/**
 * A row of a bill's payment ledger (FR-7.3, FR-7.9, FR-7.11): money received, money given back
 * against a payment, or a correction that cancels a payment or a refund entirely.
 */
enum PaymentKind: string
{
    use HasLabels;

    private const LABELS = 'payment_kind';

    case Payment = 'payment';
    case Refund = 'refund';
    case Reversal = 'reversal';
}
