<?php

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Availability may have changed for these room types over these nights (a room added, retyped,
 * (de)activated, blocked or released; bookings from M3). Dispatched inside the transaction that
 * made the change, so in M5 the Channex module can record it in the sync queue atomically
 * (IR-2.1, IR-2.2). Nothing listens yet.
 */
class AvailabilityChanged
{
    use Dispatchable;

    /**
     * @param  list<int>  $roomTypeIds
     * @param  string  $from  first night (Y-m-d, hotel calendar)
     * @param  string  $to  last night (Y-m-d)
     */
    public function __construct(
        public readonly int $hotelId,
        public readonly array $roomTypeIds,
        public readonly string $from,
        public readonly string $to,
        public readonly string $reason,
    ) {}
}
