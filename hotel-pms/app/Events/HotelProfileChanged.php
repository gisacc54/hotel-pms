<?php

namespace App\Events;

use App\Models\Hotel;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * The hotel profile changed (dispatched inside the saving transaction). In M5 the Channex module
 * listens to keep the Channex property in step (IR-1.2); nothing listens yet.
 */
class HotelProfileChanged
{
    use Dispatchable;

    /**
     * @param  list<string>  $changed  names of the changed attributes
     */
    public function __construct(public readonly Hotel $hotel, public readonly array $changed) {}
}
