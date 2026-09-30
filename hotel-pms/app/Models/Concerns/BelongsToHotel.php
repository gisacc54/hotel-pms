<?php

namespace App\Models\Concerns;

use App\Models\Hotel;
use App\Support\Hotel\CrossHotelWrite;
use App\Support\Hotel\CurrentHotel;
use App\Support\Hotel\HotelScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * For every hotel-owned model (rule 2): all queries are scoped to the current hotel (fail-closed),
 * new records get the current hotel's id, a record can never be created for another hotel while a
 * hotel is current, and hotel_id never changes. hotel_id must never be mass-assignable.
 *
 * Query-builder writes (DB::table, insert, upsert) bypass all of this: set hotel_id explicitly.
 *
 * @mixin Model
 */
trait BelongsToHotel
{
    public static function bootBelongsToHotel(): void
    {
        static::addGlobalScope(new HotelScope);

        static::creating(function (Model $model): void {
            $context = app(CurrentHotel::class);
            $given = $model->getAttribute('hotel_id');

            if ($given === null) {
                $model->setAttribute('hotel_id', $context->id());

                return;
            }

            if ($context->check() && (int) $given !== $context->id()) {
                throw CrossHotelWrite::for($model, (int) $given, $context->id());
            }
        });

        static::updating(function (Model $model): void {
            if ($model->isDirty('hotel_id')) {
                throw new LogicException('hotel_id cannot change once a record exists.');
            }
        });
    }

    /**
     * @return BelongsTo<Hotel, $this>
     */
    public function hotel(): BelongsTo
    {
        return $this->belongsTo(Hotel::class);
    }
}
