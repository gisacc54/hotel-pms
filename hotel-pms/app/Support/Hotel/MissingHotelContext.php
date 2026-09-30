<?php

namespace App\Support\Hotel;

use LogicException;

/**
 * A hotel-scoped model was queried or created with no current hotel: a route without `auth`,
 * a job without its hotel id, or a command that did not pick a hotel. Fix the caller; never
 * remove the scope.
 */
final class MissingHotelContext extends LogicException
{
    public function __construct()
    {
        parent::__construct('No current hotel. Set it with CurrentHotel::set()/run() (jobs, commands, seeders) or run the query inside an authenticated request.');
    }
}
