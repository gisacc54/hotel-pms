<?php

namespace App\Support\Hotel;

use App\Models\Hotel;

/**
 * The hotel whose name and logo brand the guest pages (log in, password reset). Version 1 runs one
 * hotel; version 4 will resolve it from the domain. Kept apart from CurrentHotel, which stays
 * fail-closed for everything else.
 */
final class HotelBranding
{
    public static function forGuests(): ?Hotel
    {
        return Hotel::query()->oldest('id')->first();
    }
}
