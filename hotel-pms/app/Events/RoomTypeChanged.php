<?php

namespace App\Events;

use App\Models\RoomType;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A room type was created, updated or deleted (dispatched inside the saving transaction). In M5
 * the Channex module listens to create/rename it in Channex (IR-1.1, IR-1.2); nothing listens yet.
 */
class RoomTypeChanged
{
    use Dispatchable;

    /**
     * @param  'created'|'updated'|'deleted'  $action
     * @param  list<string>  $changed  names of the changed attributes (updates)
     */
    public function __construct(
        public readonly RoomType $roomType,
        public readonly string $action,
        public readonly array $changed = [],
    ) {}
}
