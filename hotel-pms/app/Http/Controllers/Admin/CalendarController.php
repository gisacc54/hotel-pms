<?php

namespace App\Http\Controllers\Admin;

use App\Enums\BulkOperation;
use App\Enums\Permission;
use App\Enums\RateField;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Calendar\BulkRateUpdateRequest;
use App\Http\Requests\Admin\Calendar\SaveRateChangesRequest;
use App\Services\Calendar\CalendarGrid;
use App\Services\Rates\RateEditor;
use App\Support\Hotel\CurrentHotel;
use App\Support\Hotel\HotelClock;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The availability and rates calendar (FR-3.1–3.6). Everyone with calendar.view sees it
 * (Admin, Manager, Receptionist, Accountant); prices and restrictions change only with
 * rates.manage, room blocks only with rooms.manage — checked here on the server, not by the UI.
 */
class CalendarController extends Controller
{
    /**
     * @var list<int>
     */
    public const WINDOWS = [14, 31];

    public function index(Request $request, CalendarGrid $grid, HotelClock $clock, CurrentHotel $currentHotel): Response
    {
        $today = $clock->today();
        $last = $clock->horizonEnd();
        $days = in_array((int) $request->query('days'), self::WINDOWS, true) ? (int) $request->query('days') : self::WINDOWS[0];
        $from = $this->date($request->query('from')) ?? $today;
        $from = $from->max($today)->min($last->subDays($days - 1));
        $to = $from->addDays($days - 1);
        $user = $request->user();

        return Inertia::render('Calendar/Index', [
            'grid' => $grid->build($from, $to),
            'range' => [
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
                'days' => $days,
                'today' => $today->toDateString(),
                'last' => $last->toDateString(),
                'sizes' => self::WINDOWS,
            ],
            'can' => [
                'edit_rates' => $user->can(Permission::ManageRates),
                'block_rooms' => $user->can(Permission::ManageRooms),
            ],
            'currency' => $currentHotel->hotel()->currency,
            'fieldOptions' => RateField::options(),
            'operationOptions' => BulkOperation::options(),
        ]);
    }

    public function saveChanges(SaveRateChangesRequest $request, RateEditor $editor): RedirectResponse
    {
        $count = $editor->applyCells($request->validated('changes'), $request->user());

        return back(303)->with('success', trans_choice('flash.rates_saved', $count, ['count' => $count]));
    }

    public function bulk(BulkRateUpdateRequest $request, RateEditor $editor): RedirectResponse
    {
        $count = $editor->applyBulk($request->validated(), $request->user());

        return back(303)->with('success', trans_choice('flash.rates_bulk_saved', $count, ['count' => $count]));
    }

    private function date(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }

        $date = CarbonImmutable::createFromFormat('!Y-m-d', $value, app(HotelClock::class)->timezone());

        return $date !== false && $date->format('Y-m-d') === $value ? $date : null;
    }
}
