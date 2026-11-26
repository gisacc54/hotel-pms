<?php

namespace App\Services\Billing;

use App\Support\Hotel\CurrentHotel;
use Illuminate\Support\Facades\DB;

/**
 * The balance of many bookings in one query (FR-5.1 unpaid balances), by the same rules as
 * FolioStatements: room nights with their added taxes (or the fee of a cancelled / no-show
 * booking), plus extras and discounts, less the room charges an OTA collected, less payments.
 */
final class BillingTotals
{
    public function __construct(private readonly CurrentHotel $currentHotel) {}

    /**
     * @param  list<int>  $bookingIds
     * @return array<int, string> booking id => balance (decimal string, main currency)
     */
    public function balances(array $bookingIds): array
    {
        if ($bookingIds === []) {
            return [];
        }

        $ids = '{'.implode(',', array_map('intval', $bookingIds)).'}';

        $rows = DB::select(<<<'SQL'
            WITH b AS (
                SELECT id, status, payment_collect, cancellation_fee
                FROM bookings
                WHERE hotel_id = ? AND id = ANY (?::bigint[])
            ),
            rooms AS (
                SELECT n.booking_id, sum(n.price + n.tax_added) AS total
                FROM booking_room_nights AS n
                JOIN booking_rooms AS r ON r.id = n.booking_room_id AND r.status = 'active'
                WHERE n.booking_id IN (SELECT id FROM b)
                GROUP BY n.booking_id
            ),
            lines AS (
                SELECT booking_id, sum(amount + tax_added) AS total
                FROM folio_lines
                WHERE booking_id IN (SELECT id FROM b)
                GROUP BY booking_id
            ),
            paid AS (
                SELECT booking_id, sum(hotel_amount) AS total
                FROM payments
                WHERE booking_id IN (SELECT id FROM b)
                GROUP BY booking_id
            )
            SELECT b.id,
                (CASE WHEN b.status IN ('cancelled', 'no_show') THEN coalesce(b.cancellation_fee, 0) ELSE coalesce(rooms.total, 0) END
                    + coalesce(lines.total, 0)
                    - CASE WHEN b.payment_collect = 'ota' AND b.status NOT IN ('cancelled', 'no_show') THEN coalesce(rooms.total, 0) ELSE 0 END
                    - coalesce(paid.total, 0))::numeric(15, 2)::text AS balance
            FROM b
            LEFT JOIN rooms ON rooms.booking_id = b.id
            LEFT JOIN lines ON lines.booking_id = b.id
            LEFT JOIN paid ON paid.booking_id = b.id
            SQL, [$this->currentHotel->id(), $ids]);

        $balances = [];

        foreach ($rows as $row) {
            $balances[(int) $row->id] = (string) $row->balance;
        }

        return $balances;
    }
}
