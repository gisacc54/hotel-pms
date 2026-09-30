<?php

namespace App\Support\Hotel;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Code tried to create a record for another hotel than the current one.
 */
final class CrossHotelWrite extends LogicException
{
    public static function for(Model $model, int $givenHotelId, int $currentHotelId): self
    {
        return new self(sprintf(
            'Refusing to create %s for hotel %d while the current hotel is %d.',
            $model::class,
            $givenHotelId,
            $currentHotelId,
        ));
    }
}
