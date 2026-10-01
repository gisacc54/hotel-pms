<?php

namespace App\Http\Controllers\Admin\Bookings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Bookings\CancelBookingRequest;
use App\Models\Booking;
use App\Services\Bookings\BookingCancellationService;
use Illuminate\Http\RedirectResponse;

/**
 * Cancel a booking (FR-4.8) or mark it as a no-show (FR-4.14), with the policy fee or waived.
 */
class BookingCancellationController extends Controller
{
    public function cancel(CancelBookingRequest $request, Booking $booking, BookingCancellationService $cancellations): RedirectResponse
    {
        $cancellations->cancel($booking, $request->validated('reason'), $request->boolean('waive_fee'), $request->user());

        return back(303)->with('success', __('flash.booking_cancelled', ['number' => $booking->number]));
    }

    public function noShow(CancelBookingRequest $request, Booking $booking, BookingCancellationService $cancellations): RedirectResponse
    {
        $cancellations->markNoShow($booking, $request->boolean('waive_fee'), $request->user());

        return back(303)->with('success', __('flash.booking_no_show', ['number' => $booking->number]));
    }
}
