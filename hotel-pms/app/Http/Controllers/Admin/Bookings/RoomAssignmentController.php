<?php

namespace App\Http\Controllers\Admin\Bookings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Bookings\RoomChangeRequest;
use App\Models\BookingRoom;
use App\Models\RatePlan;
use App\Models\Room;
use App\Services\Bookings\StayService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * A booked room's physical room (FR-4.12, FR-5.5): assign or remove it before arrival, move an
 * in-house guest, extend the stay.
 */
class RoomAssignmentController extends Controller
{
    public function assign(RoomChangeRequest $request, BookingRoom $bookingRoom, StayService $stays): RedirectResponse
    {
        $room = Room::query()->findOrFail((int) $request->validated('room_id'));
        $stays->assign($bookingRoom, $room, $request->user());

        return back(303)->with('success', __('flash.room_assigned', ['room' => $room->number]));
    }

    public function unassign(Request $request, BookingRoom $bookingRoom, StayService $stays): RedirectResponse
    {
        $stays->unassign($bookingRoom, $request->user());

        return back(303)->with('success', __('flash.room_unassigned'));
    }

    public function move(RoomChangeRequest $request, BookingRoom $bookingRoom, StayService $stays): RedirectResponse
    {
        $room = Room::query()->findOrFail((int) $request->validated('room_id'));
        $plan = $request->validated('rate_plan_id') !== null ? RatePlan::query()->findOrFail((int) $request->validated('rate_plan_id')) : null;

        $stays->move($bookingRoom, $room, $request->validated('reason'), $plan, $request->boolean('override'), $request->user());

        return back(303)->with('success', __('flash.room_moved', ['room' => $room->number]));
    }

    public function extend(RoomChangeRequest $request, BookingRoom $bookingRoom, StayService $stays): RedirectResponse
    {
        $stays->extend($bookingRoom, $request->validated('departure'), $request->user());

        return back(303)->with('success', __('flash.stay_extended'));
    }
}
