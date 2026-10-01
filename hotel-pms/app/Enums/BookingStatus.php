<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabels;

/**
 * A booking's status (FR-4.4).
 */
enum BookingStatus: string
{
    use HasLabels;

    private const LABELS = 'booking_status';

    case Confirmed = 'confirmed';
    case CheckedIn = 'checked_in';
    case CheckedOut = 'checked_out';
    case Cancelled = 'cancelled';
    case NoShow = 'no_show';

    /**
     * Statuses whose nights use up rooms (availability, room assignments).
     *
     * @return list<self>
     */
    public static function holdingRooms(): array
    {
        return [self::Confirmed, self::CheckedIn];
    }

    public function holdsRooms(): bool
    {
        return in_array($this, self::holdingRooms(), true);
    }
}
