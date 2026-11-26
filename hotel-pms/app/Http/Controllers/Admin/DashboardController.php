<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Models\RatePlan;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\Tax;
use App\Models\User;
use App\Services\FrontDesk\TodayBoard;
use App\Support\Hotel\CurrentHotel;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Today (FR-5.1): the front desk's day for staff who see bookings (with the hotel's check-out
 * time, "H:i", and the guests who still owe money), the rooms to clean for housekeeping, and the
 * hotel's setup progress for admins until it is complete. Each part is sent only to users whose
 * permissions allow it.
 */
class DashboardController extends Controller
{
    public function __invoke(Request $request, CurrentHotel $currentHotel, TodayBoard $board): Response
    {
        $user = $request->user();
        $hotel = $currentHotel->hotel();
        $seesBookings = $user->can(Permission::ViewBookings);

        return Inertia::render('Dashboard', [
            'today' => $seesBookings ? $board->bookings() : null,
            'checkOutTime' => $seesBookings ? substr((string) $hotel->check_out_time, 0, 5) : null,
            'unpaid' => $seesBookings ? $board->unpaidBalances() : null,
            'roomsToClean' => $seesBookings || $user->can(Permission::UpdateRoomStatus) ? $board->roomsToClean() : null,
            'activity' => $seesBookings ? $board->recentActivity() : null,
            'setup' => [
                'hotel_profile_complete' => $hotel->missingProfileFields() === [],
                'staff_count' => User::query()->inCurrentHotel()->where('is_active', true)->count(),
                'room_type_count' => RoomType::query()->where('is_active', true)->count(),
                'room_count' => Room::query()->where('is_active', true)->count(),
                'rate_plan_count' => RatePlan::query()->where('is_active', true)->count(),
                'tax_count' => Tax::query()->where('is_active', true)->count(),
            ],
        ]);
    }
}
