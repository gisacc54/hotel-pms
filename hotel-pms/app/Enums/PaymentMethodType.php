<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabels;

/**
 * The kind of a payment method (FR-2.12); reports group payments by it.
 */
enum PaymentMethodType: string
{
    use HasLabels;

    private const LABELS = 'payment_method_type';

    case Cash = 'cash';
    case Card = 'card';
    case MobileMoney = 'mobile_money';
    case BankTransfer = 'bank_transfer';
    case Other = 'other';
}
