<?php

namespace App\Enums;

/**
 * What holds a room for a date range (room_assignments): a maintenance block now, a guest stay
 * from Milestone 3.
 */
enum AssignmentKind: string
{
    case Block = 'block';
    case Booking = 'booking';
}
