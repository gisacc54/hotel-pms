<?php

namespace App\Http\Controllers\Admin\Bookings;

use App\Enums\BookingRoomStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Bookings\UpdateBookingDetailsRequest;
use App\Http\Requests\Admin\Bookings\UpdateBookingRequest;
use App\Models\Booking;
use App\Models\BookingRoom;
use App\Services\Bookings\BookingNotChangeable;
use App\Services\Bookings\BookingService;
use App\Support\Hotel\HotelClock;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Changing a booking (FR-4.7): its stay (dates, rooms, types, plans, guests) until check-in, for
 * direct bookings only (FR-4.9); its arrival time and notes at any time.
 */
class BookingChangeController extends Controller
{
    public function edit(Booking $booking, BookingService $bookings, HotelClock $clock): Response|RedirectResponse
    {
        try {
            $bookings->ensureStayChangeable($booking);
        } catch (BookingNotChangeable $e) {
            return redirect()->route('admin.bookings.show', $booking)->with('error', $e->getMessage());
        }

        $booking->load(['guest:id,first_name,last_name', 'rooms']);

        return Inertia::render('Bookings/Edit', [
            ...BookingController::formOptions($clock),
            'booking' => [
                'id' => $booking->id,
                'number' => $booking->number,
                'source' => $booking->source->value,
                'guest' => $booking->guest->fullName(),
                'currency' => $booking->currency,
                'total_amount' => $booking->total_amount,
            ],
            'rooms' => $booking->rooms->filter(fn (BookingRoom $room): bool => $room->status === BookingRoomStatus::Active)->map(fn (BookingRoom $room): array => [
                'id' => $room->id,
                'room_type_id' => (string) $room->room_type_id,
                'rate_plan_id' => (string) $room->rate_plan_id,
                'arrival' => $room->arrival->toDateString(),
                'departure' => $room->departure->toDateString(),
                'adults' => (string) $room->adults,
                'children' => (string) $room->children,
            ])->values()->all(),
        ]);
    }

    public function update(UpdateBookingRequest $request, Booking $booking, BookingService $bookings): RedirectResponse
    {
        $bookings->modify($booking, $request->validated(), $request->user());

        return redirect()->route('admin.bookings.show', $booking)->with('success', __('flash.booking_modified', ['number' => $booking->number]));
    }

    public function details(UpdateBookingDetailsRequest $request, Booking $booking, BookingService $bookings): RedirectResponse
    {
        $bookings->updateDetails($booking, $request->validated(), $request->user());

        return back(303)->with('success', __('flash.booking_details_saved'));
    }
}
