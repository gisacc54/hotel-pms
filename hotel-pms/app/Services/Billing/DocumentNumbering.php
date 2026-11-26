<?php

namespace App\Services\Billing;

use App\Support\Hotel\CurrentHotel;
use App\Support\Hotel\HotelClock;
use App\Support\Numbers\DocumentNumbers;

/**
 * Gapless numbers for invoices, receipts and credit notes (FR-2.14, FR-7.8) in the hotel's
 * formats: {n} is the number; with {year} the numbering restarts every year. Take a number
 * inside the transaction that saves the document, so a rollback gives it back.
 */
final class DocumentNumbering
{
    public const INVOICE = 'invoice';

    public const RECEIPT = 'receipt';

    public const CREDIT_NOTE = 'credit_note';

    public function __construct(
        private readonly DocumentNumbers $numbers,
        private readonly CurrentHotel $currentHotel,
        private readonly HotelClock $clock,
    ) {}

    public function next(string $series): string
    {
        $hotel = $this->currentHotel->hotel();
        $format = match ($series) {
            self::INVOICE => $hotel->invoice_number_format,
            self::RECEIPT => $hotel->receipt_number_format,
            self::CREDIT_NOTE => $hotel->credit_note_number_format,
        };
        $yearly = str_contains($format, '{year}');

        return $this->numbers->next($series, $yearly ? $this->clock->today()->format('Y') : '', str_replace('{year}', '{period}', $format));
    }
}
