<?php

namespace App\Http\Controllers\Admin\Bookings;

use App\Enums\BookingRoomStatus;
use App\Enums\BookingStatus;
use App\Enums\DocumentType;
use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Bookings\CheckInRequest;
use App\Models\Booking;
use App\Models\BookingRoom;
use App\Models\GuestDocument;
use App\Models\Hotel;
use App\Models\Room;
use App\Services\Bookings\BookingNotChangeable;
use App\Services\Bookings\StayService;
use App\Support\Hotel\CurrentHotel;
use App\Support\Hotel\HotelClock;
use App\Support\Intl;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Check-in (FR-5.2, FR-5.3), check-out (FR-5.4) and the printable registration card (FR-5.8).
 */
class StayController extends Controller
{
    public function checkInForm(Request $request, Booking $booking, StayService $stays, HotelClock $clock): Response|RedirectResponse
    {
        $today = $clock->today()->toDateString();

        if ($booking->status !== BookingStatus::Confirmed) {
            return redirect()->route('admin.bookings.show', $booking)->with('error', __('bookings.errors.not_confirmed', ['status' => $booking->status->label()]));
        }

        if ($today < $booking->arrival->toDateString()) {
            return redirect()->route('admin.bookings.show', $booking)->with('error', __('bookings.errors.check_in_early', ['date' => $booking->arrival->toDateString()]));
        }

        $booking->load(['guest', 'rooms.roomType:id,name,code', 'rooms.ratePlan:id,name']);
        $guest = $booking->guest;

        return Inertia::render('Bookings/CheckIn', [
            'booking' => [
                'id' => $booking->id,
                'number' => $booking->number,
                'arrival' => $booking->arrival->toDateString(),
                'departure' => $booking->departure->toDateString(),
                'nights' => $booking->nightsCount(),
                'arrival_time' => $booking->arrival_time,
                'notes' => $booking->notes,
            ],
            'guest' => [
                ...$guest->only(['id', 'first_name', 'last_name', 'email', 'phone', 'nationality', 'country_code', 'address', 'city']),
                'date_of_birth' => $guest->date_of_birth?->toDateString(),
            ],
            'documents' => GuestDocument::query()->where('guest_id', $guest->id)->orderByDesc('id')->get()->map(fn (GuestDocument $document): array => [
                'id' => $document->id,
                'type_label' => $document->type->label(),
                'masked' => $document->masked(),
                'issuing_country' => $document->issuing_country,
                'expiry_date' => $document->expiry_date?->toDateString(),
                'expired' => $document->expiry_date !== null && $document->expiry_date->toDateString() < $today,
                'verified_at' => $document->verified_at?->toIso8601String(),
            ])->all(),
            'rooms' => $booking->rooms->filter(fn (BookingRoom $room): bool => $room->status === BookingRoomStatus::Active)
                ->map(fn (BookingRoom $room): array => self::roomChoice($room, $stays, max($today, $room->arrival->toDateString())))->values()->all(),
            'can' => ['override' => $request->user()->can(Permission::OverrideRoomStatus)],
            'countries' => collect(Intl::countries())->map(fn (string $name, string $code): array => ['value' => $code, 'label' => $name])->values()->all(),
            'documentTypes' => DocumentType::options(),
        ]);
    }

    public function checkIn(CheckInRequest $request, Booking $booking, StayService $stays): RedirectResponse
    {
        $stays->checkIn($booking, $request->validated(), $request->user());

        return redirect()->route('admin.bookings.show', $booking)->with('success', __('flash.checked_in', ['name' => $booking->guest->fullName()]));
    }

    public function checkOut(Request $request, Booking $booking, StayService $stays): RedirectResponse
    {
        $stays->checkOut($booking, $request->user());

        return back(303)->with('success', __('flash.checked_out', ['number' => $booking->number]));
    }

    public function registrationCard(Booking $booking, StayService $stays, CurrentHotel $currentHotel, HotelClock $clock): View
    {
        if (! $booking->status->holdsRooms() && $booking->status !== BookingStatus::CheckedOut) {
            throw BookingNotChangeable::because('not_confirmed', ['status' => $booking->status->label()]);
        }

        $booking->load(['guest', 'rooms.roomType:id,name', 'rooms.ratePlan:id,name']);
        /** @var Hotel $hotel */
        $hotel = $currentHotel->hotel();

        return view('admin.registration-card', [
            'hotel' => $hotel,
            'booking' => $booking,
            'guest' => $booking->guest,
            'document' => GuestDocument::query()->where('guest_id', $booking->guest_id)->orderByRaw('verified_at IS NULL')->orderByDesc('id')->first(),
            'rooms' => $booking->rooms->filter(fn (BookingRoom $room): bool => $room->status === BookingRoomStatus::Active)->map(fn (BookingRoom $room): array => [
                'type' => $room->roomType?->name,
                'plan' => $room->ratePlan?->name,
                'numbers' => $stays->currentRooms($room)->pluck('number')->implode(', '),
                'arrival' => $room->arrival,
                'departure' => $room->departure,
                'adults' => $room->adults,
                'children' => $room->children,
            ])->values(),
            'printedAt' => $clock->now(),
        ]);
    }

    /**
     * A booked room with its current room and the free rooms to choose from (clean first; the
     * booked type first).
     *
     * @return array<string, mixed>
     */
    public static function roomChoice(BookingRoom $room, StayService $stays, string $from): array
    {
        $current = $stays->currentRooms($room)->last();
        $options = $stays->freeRooms($from, $room->departure->toDateString(), [$room->id])
            ->sortBy(fn (Room $option): int => $option->room_type_id === $room->room_type_id ? 0 : 1)
            ->values();

        return [
            'id' => $room->id,
            'position' => $room->position,
            'room_type' => ['id' => $room->room_type_id, 'name' => $room->roomType?->name, 'code' => $room->roomType?->code],
            'rate_plan' => $room->ratePlan?->name,
            'arrival' => $room->arrival->toDateString(),
            'departure' => $room->departure->toDateString(),
            'adults' => $room->adults,
            'children' => $room->children,
            'current' => $current ? ['id' => $current->id, 'number' => $current->number, 'status' => $current->housekeeping_status->value] : null,
            'options' => self::options($options, $current, $room),
            'suggested_room_id' => $options->first(fn (Room $option): bool => $option->room_type_id === $room->room_type_id)?->id,
        ];
    }

    /**
     * @param  Collection<int, Room>  $options
     * @return list<array<string, mixed>>
     */
    private static function options(Collection $options, ?Room $current, BookingRoom $room): array
    {
        return $options->map(fn (Room $option): array => [
            'id' => $option->id,
            'number' => $option->number,
            'type' => $option->roomType?->code,
            'type_id' => $option->room_type_id,
            'status' => $option->housekeeping_status->value,
            'same_type' => $option->room_type_id === $room->room_type_id,
            'current' => $option->id === $current?->id,
        ])->all();
    }
}
