<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Services\FrontDesk\RoomChart;
use App\Support\Hotel\HotelClock;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The room chart (FR-4.12): rooms × days with stays, blocks and unassigned booked rooms. Staff
 * who manage bookings drag a stay to another room (same dates) before arrival; the front desk
 * moves in-house guests the same way, with a reason.
 */
class RoomChartController extends Controller
{
    /**
     * @var list<int>
     */
    private const DAYS = [7, 14, 30];

    public function __invoke(Request $request, RoomChart $chart, HotelClock $clock): Response
    {
        $today = $clock->today();
        $days = in_array((int) $request->query('days'), self::DAYS, true) ? (int) $request->query('days') : 14;
        $from = is_string($request->query('from')) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $request->query('from')) === 1
            ? CarbonImmutable::createFromFormat('!Y-m-d', $request->query('from'))
            : $today->subDay();
        $from = $from ?: $today->subDay();
        $to = $from->addDays($days - 1);
        $user = $request->user();

        return Inertia::render('RoomChart/Index', [
            ...$chart->build($from, $to),
            'range' => [
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
                'days' => $days,
                'today' => $today->toDateString(),
                'dates' => array_map(fn ($day): string => $day->toDateString(), iterator_to_array(CarbonPeriod::create($from, $to))),
                'options' => self::DAYS,
            ],
            'can' => [
                'assign' => $user->can(Permission::ManageBookings),
                'move' => $user->can(Permission::CheckInOut),
            ],
        ]);
    }
}
