<?php

namespace App\Http\Controllers\Admin\Bookings;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Services\Bookings\BookingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Send the booking confirmation email again (FR-4.15).
 */
class BookingConfirmationController extends Controller
{
    public function __invoke(Request $request, Booking $booking, BookingService $bookings): RedirectResponse
    {
        if ($booking->isOta()) {
            return back(303)->with('error', __('bookings.errors.ota_confirmation'));
        }

        if (blank($booking->guest?->email)) {
            return back(303)->with('error', __('bookings.errors.no_email'));
        }

        $bookings->sendConfirmation($booking, $request->user());

        return back(303)->with('success', __('flash.confirmation_sent'));
    }
}
