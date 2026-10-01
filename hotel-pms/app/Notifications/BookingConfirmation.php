<?php

namespace App\Notifications;

use App\Models\Booking;
use App\Models\Hotel;
use App\Support\Hotel\CurrentHotel;
use App\Support\Money\Money;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The booking confirmation email to the guest of a direct booking (FR-4.15). Queued, and sent
 * only after the booking is committed. Holds ids, not models, so the worker reads the booking
 * fresh for its hotel.
 */
class BookingConfirmation extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly int $bookingId, public readonly int $hotelId)
    {
        $this->afterCommit();
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return app(CurrentHotel::class)->run($this->hotelId, function (): MailMessage {
            $hotel = Hotel::query()->findOrFail($this->hotelId);
            $booking = Booking::query()->with(['guest', 'rooms.roomType', 'rooms.ratePlan'])->findOrFail($this->bookingId);
            $format = fn ($date): string => $date->translatedFormat('D j M Y');

            $message = (new MailMessage)
                ->subject(__('mail.booking_confirmation.subject', ['hotel' => $hotel->name, 'number' => $booking->number]))
                ->greeting(__('mail.booking_confirmation.greeting', ['name' => $booking->guest->first_name]))
                ->line(__('mail.booking_confirmation.intro', ['hotel' => $hotel->name]))
                ->line(__('mail.booking_confirmation.number', ['number' => $booking->number]))
                ->line(__('mail.booking_confirmation.dates', [
                    'arrival' => $format($booking->arrival),
                    'departure' => $format($booking->departure),
                    'check_in' => $hotel->check_in_time,
                    'check_out' => $hotel->check_out_time,
                ]));

            foreach ($booking->rooms as $room) {
                $message->line(__('mail.booking_confirmation.room', [
                    'type' => $room->roomType?->name,
                    'plan' => $room->ratePlan?->name,
                    'adults' => $room->adults,
                    'children' => $room->children,
                ]));
            }

            return $message
                ->line(__('mail.booking_confirmation.total', ['amount' => Money::of($booking->total_amount, $booking->currency)->format($hotel->locale ?? 'en')]))
                ->line(__('mail.booking_confirmation.outro'))
                ->salutation(__('mail.booking_confirmation.salutation', ['hotel' => $hotel->name]));
        });
    }
}
