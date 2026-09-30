<?php

namespace App\Support\Hotel;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Limits every query of a hotel-owned model to the current hotel. Fail-closed: without a
 * current hotel the query throws MissingHotelContext instead of silently returning all hotels.
 * The scope object is shared per model class, so the hotel is resolved inside apply().
 */
final class HotelScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $builder->where($model->qualifyColumn('hotel_id'), app(CurrentHotel::class)->id());
    }
}
