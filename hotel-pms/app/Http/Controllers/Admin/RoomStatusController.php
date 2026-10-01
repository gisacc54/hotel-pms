<?php

namespace App\Http\Controllers\Admin;

use App\Enums\HousekeepingStatus;
use App\Http\Controllers\Controller;
use App\Models\Room;
use App\Services\Housekeeping\RoomStatusService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Mark a room clean, inspected or dirty (FR-8.1; the full housekeeping screens come in M6).
 */
class RoomStatusController extends Controller
{
    public function __invoke(Request $request, Room $room, RoomStatusService $statuses): RedirectResponse
    {
        $validated = $request->validate(['status' => ['required', Rule::enum(HousekeepingStatus::class)]]);
        $status = HousekeepingStatus::from($validated['status']);

        $statuses->set($room, $status, 'housekeeping', $request->user());

        return back(303)->with('success', __('flash.room_status_changed', ['room' => $room->number, 'status' => $status->label()]));
    }
}
