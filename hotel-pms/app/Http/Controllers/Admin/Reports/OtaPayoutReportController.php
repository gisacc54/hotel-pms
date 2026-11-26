<?php

namespace App\Http\Controllers\Admin\Reports;

use App\Http\Controllers\Controller;
use App\Support\Hotel\CurrentHotel;
use App\Support\Money\Money;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Expected OTA payouts (FR-7.14, FR-9.7): bookings an OTA collected, what it owes the hotel (room
 * charges less commission, as OtaPayoutService computes it), what reached the bank and what is
 * still outstanding.
 */
class OtaPayoutReportController extends Controller
{
    private const LIMIT = 300;

    public function index(Request $request, CurrentHotel $currentHotel): Response
    {
        $hotel = $currentHotel->hotel();
        $pending = $request->query('show') !== 'all';

        $rows = collect(DB::select(<<<'SQL'
            SELECT b.id, b.number, b.ota_name, b.ota_reservation_code, b.arrival::text AS arrival, b.departure::text AS departure,
                b.status, g.first_name, g.last_name,
                coalesce(r.total, 0)::text AS room_total, coalesce(b.ota_commission, 0)::text AS commission, coalesce(p.total, 0)::text AS received
            FROM bookings AS b
            JOIN guests AS g ON g.id = b.guest_id
            LEFT JOIN (
                SELECT n.booking_id, sum(n.price + n.tax_added) AS total
                FROM booking_room_nights AS n
                JOIN booking_rooms AS br ON br.id = n.booking_room_id AND br.status = 'active'
                WHERE n.hotel_id = ?
                GROUP BY n.booking_id
            ) AS r ON r.booking_id = b.id
            LEFT JOIN (SELECT booking_id, sum(amount) AS total FROM ota_payouts WHERE hotel_id = ? GROUP BY booking_id) AS p ON p.booking_id = b.id
            WHERE b.hotel_id = ? AND b.payment_collect = 'ota' AND b.status NOT IN ('cancelled', 'no_show')
            ORDER BY b.arrival DESC, b.id DESC
            SQL, [$hotel->id, $hotel->id, $hotel->id]))
            ->map(function (object $row) use ($hotel): array {
                $expected = Money::of($row->room_total, $hotel->currency)->minus(Money::of($row->commission, $hotel->currency));
                $received = Money::of($row->received, $hotel->currency);

                return [
                    'id' => $row->id,
                    'number' => $row->number,
                    'guest' => trim($row->first_name.' '.$row->last_name),
                    'ota_name' => $row->ota_name,
                    'ota_reservation_code' => $row->ota_reservation_code,
                    'arrival' => $row->arrival,
                    'departure' => $row->departure,
                    'status' => $row->status,
                    'expected' => $expected->toDecimal(),
                    'commission' => $row->commission,
                    'received' => $received->toDecimal(),
                    'outstanding' => $expected->minus($received)->toDecimal(),
                ];
            })
            ->when($pending, fn ($rows) => $rows->reject(fn (array $row): bool => Money::of($row['outstanding'], $hotel->currency)->isZero()))
            ->take(self::LIMIT)
            ->values();

        return Inertia::render('Reports/OtaPayouts', [
            'rows' => $rows->all(),
            'show' => $pending ? 'pending' : 'all',
            'currency' => $hotel->currency,
            'totals' => [
                'expected' => Money::sum($rows->map(fn (array $row): Money => Money::of($row['expected'], $hotel->currency))->all(), $hotel->currency)->toDecimal(),
                'received' => Money::sum($rows->map(fn (array $row): Money => Money::of($row['received'], $hotel->currency))->all(), $hotel->currency)->toDecimal(),
                'outstanding' => Money::sum($rows->map(fn (array $row): Money => Money::of($row['outstanding'], $hotel->currency))->all(), $hotel->currency)->toDecimal(),
            ],
        ]);
    }
}
