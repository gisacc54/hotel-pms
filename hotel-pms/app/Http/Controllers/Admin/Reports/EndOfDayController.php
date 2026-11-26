<?php

namespace App\Http\Controllers\Admin\Reports;

use App\Http\Controllers\Controller;
use App\Services\Billing\BillingDocuments;
use App\Services\Billing\EndOfDayReport;
use App\Support\Hotel\HotelClock;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\View\View;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The end-of-day report (FR-9.4): one hotel date's payments by method and by staff member, on
 * screen, printed or as PDF. A daily list (reports.view_daily_lists).
 */
class EndOfDayController extends Controller
{
    public function index(Request $request, EndOfDayReport $report, HotelClock $clock): Response
    {
        $date = $this->date($request, $clock);

        return Inertia::render('Reports/EndOfDay', [
            'report' => $report->for($date),
            'today' => $clock->today()->toDateString(),
        ]);
    }

    public function print(Request $request, EndOfDayReport $report, BillingDocuments $documents, HotelClock $clock): View
    {
        return view('documents.end-of-day', $documents->endOfDayData($report->for($this->date($request, $clock))));
    }

    public function pdf(Request $request, EndOfDayReport $report, BillingDocuments $documents, HotelClock $clock): HttpResponse
    {
        $date = $this->date($request, $clock);

        return response($documents->endOfDayPdf($report->for($date)), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="end-of-day-'.$date.'.pdf"',
        ]);
    }

    /**
     * The requested hotel date (Y-m-d, not in the future), or today.
     */
    private function date(Request $request, HotelClock $clock): string
    {
        $today = $clock->today()->toDateString();
        $date = $request->query('date');

        return is_string($date) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1 && checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4)) && $date <= $today
            ? $date
            : $today;
    }
}
