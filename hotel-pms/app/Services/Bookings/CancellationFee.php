<?php

namespace App\Services\Bookings;

use App\Support\Money\Money;

/**
 * What cancelling a booking (or marking it no-show) costs today (FR-4.8, FR-4.14), per room from
 * the cancellation policy agreed when it was booked.
 */
final class CancellationFee
{
    /**
     * @param  list<array{booking_room_id: int, policy: array<string, mixed>|null, free_until: string|null, amount: Money}>  $rooms
     * @param  'ota'|null  $note  'ota' when the OTA's own policy applies (no fee computed here)
     */
    public function __construct(
        public readonly Money $amount,
        public readonly array $rooms,
        public readonly ?string $note = null,
    ) {}

    /**
     * The last day cancelling is free for every room: null when no room has a policy with a free
     * period, or when a room is non-refundable.
     */
    public function freeUntil(): ?string
    {
        $withPolicy = array_values(array_filter($this->rooms, fn (array $room): bool => $room['policy'] !== null));
        $dates = array_column($withPolicy, 'free_until');

        return $dates === [] || in_array(null, $dates, true) ? null : min($dates);
    }

    /**
     * @return array{amount: string, free_until: string|null, note: string|null, policies: list<string>}
     */
    public function toArray(): array
    {
        return [
            'amount' => $this->amount->toDecimal(),
            'free_until' => $this->freeUntil(),
            'note' => $this->note,
            'policies' => array_values(array_unique(array_filter(array_map(fn (array $room): ?string => $room['policy']['name'] ?? null, $this->rooms)))),
        ];
    }
}
