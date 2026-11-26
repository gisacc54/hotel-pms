<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabels;

/**
 * An invoice, or a credit note that cancels one (FR-7.8, FR-7.9).
 */
enum InvoiceType: string
{
    use HasLabels;

    private const LABELS = 'invoice_type';

    case Invoice = 'invoice';
    case CreditNote = 'credit_note';
}
