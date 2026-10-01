<?php

namespace App\Support\Numbers;

use App\Support\Hotel\CurrentHotel;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Gapless document numbers per hotel, series and period (FR-4.3; invoices and receipts in M4,
 * FR-7.8). The sequence row is locked until the caller's transaction ends, so two bookings never
 * get the same number and a rolled-back booking gives its number back.
 */
final class DocumentNumbers
{
    public function __construct(private readonly CurrentHotel $currentHotel) {}

    /**
     * @param  string  $format  e.g. "B-{period}-{n}" → "B-2026-00042"
     */
    public function next(string $series, string $period, string $format, int $digits = 5): string
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Document numbers must be taken inside the transaction that uses them.');
        }

        $hotelId = $this->currentHotel->id();
        $now = now();

        DB::table('document_sequences')->insertOrIgnore([
            'hotel_id' => $hotelId, 'series' => $series, 'period' => $period, 'next_value' => 1, 'created_at' => $now, 'updated_at' => $now,
        ]);

        $sequence = DB::table('document_sequences')
            ->where('hotel_id', $hotelId)->where('series', $series)->where('period', $period)
            ->lockForUpdate()
            ->first(['id', 'next_value']);

        DB::table('document_sequences')->where('id', $sequence->id)->update(['next_value' => $sequence->next_value + 1, 'updated_at' => $now]);

        return strtr($format, ['{period}' => $period, '{n}' => str_pad((string) $sequence->next_value, $digits, '0', STR_PAD_LEFT)]);
    }
}
