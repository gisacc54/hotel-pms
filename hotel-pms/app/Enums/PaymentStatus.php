<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabels;

/**
 * A booking's payment status (FR-7.5–7.7); maintained by billing from Milestone 4.
 */
enum PaymentStatus: string
{
    use HasLabels;

    private const LABELS = 'payment_status';

    case Unpaid = 'unpaid';
    case DepositPaid = 'deposit_paid';
    case PartlyPaid = 'partly_paid';
    case Paid = 'paid';
    case PrepaidViaOta = 'prepaid_via_ota';
    case Refunded = 'refunded';
}
