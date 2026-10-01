<?php

namespace App\Enums;

/**
 * A room line of a booking: active, or cancelled when an OTA or a modification removes it
 * (kept for history, never deleted).
 */
enum BookingRoomStatus: string
{
    case Active = 'active';
    case Cancelled = 'cancelled';
}
