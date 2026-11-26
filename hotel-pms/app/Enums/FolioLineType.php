<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabels;

/**
 * A charge posted to a bill (FR-7.2, FR-7.10). Room nights and cancellation fees are not posted:
 * the bill reads them from the booking.
 */
enum FolioLineType: string
{
    use HasLabels;

    private const LABELS = 'folio_line_type';

    case Extra = 'extra';
    case Discount = 'discount';
}
