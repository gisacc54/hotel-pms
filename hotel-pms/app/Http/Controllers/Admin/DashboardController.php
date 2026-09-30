<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\RatePlan;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\Tax;
use App\Models\User;
use App\Support\Hotel\CurrentHotel;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The start page. Until the front desk dashboard arrives (FR-5.1, M3) it shows the hotel's
 * setup progress; the UI only links to what the user may open.
 */
class DashboardController extends Controller
{
    public function __invoke(CurrentHotel $currentHotel): Response
    {
        $hotel = $currentHotel->hotel();

        return Inertia::render('Dashboard', [
            'setup' => [
                'hotel_profile_complete' => filled($hotel->address) && filled($hotel->phone) && filled($hotel->email),
                'staff_count' => User::query()->inCurrentHotel()->where('is_active', true)->count(),
                'room_type_count' => RoomType::query()->where('is_active', true)->count(),
                'room_count' => Room::query()->where('is_active', true)->count(),
                'rate_plan_count' => RatePlan::query()->where('is_active', true)->count(),
                'tax_count' => Tax::query()->where('is_active', true)->count(),
            ],
        ]);
    }
}
