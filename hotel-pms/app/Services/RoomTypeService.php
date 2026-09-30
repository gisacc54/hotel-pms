<?php

namespace App\Services;

use App\Events\RoomTypeChanged;
use App\Models\RoomType;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Room types (FR-2.2). Writes run in a transaction, are logged (LogsActivity) and dispatch
 * RoomTypeChanged, the point where the Channex module will pick changes up (IR-1.2, M5).
 */
final class RoomTypeService
{
    /**
     * @param  array<string, mixed>  $attributes  validated fillable attributes
     *
     * @throws ValidationException when another request saved the same code or name first
     */
    public function create(array $attributes): RoomType
    {
        return $this->guardUniqueness(function () use ($attributes): RoomType {
            $roomType = RoomType::query()->create($attributes);

            RoomTypeChanged::dispatch($roomType, 'created');

            return $roomType;
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     *
     * @throws ValidationException
     */
    public function update(RoomType $roomType, array $attributes): RoomType
    {
        return $this->guardUniqueness(function () use ($roomType, $attributes): RoomType {
            $roomType->fill($attributes);
            $changed = array_keys($roomType->getDirty());
            $roomType->save();

            if ($changed !== []) {
                RoomTypeChanged::dispatch($roomType, 'updated', $changed);
            }

            return $roomType;
        });
    }

    /**
     * Why the room type cannot be deleted, or null when it can: a Channex mapping, rooms or rate
     * plans (bookings from M3) keep it. Deactivate it instead.
     */
    public function deleteBlockedReason(RoomType $roomType): ?string
    {
        return match (true) {
            $roomType->isMappedToChannex() => __('room_types.errors.mapped'),
            $roomType->rooms()->exists() => __('room_types.errors.has_rooms'),
            $roomType->ratePlans()->exists() => __('room_types.errors.has_rate_plans'),
            default => null,
        };
    }

    public function delete(RoomType $roomType): void
    {
        DB::transaction(function () use ($roomType): void {
            $roomType->delete();

            RoomTypeChanged::dispatch($roomType, 'deleted');
        });
    }

    /**
     * Runs the write in its own transaction (a savepoint inside an outer one) and turns a unique
     * violation from a concurrent save into the same validation error the form request gives.
     *
     * @template TResult
     *
     * @param  callable(): TResult  $write
     * @return TResult
     */
    private function guardUniqueness(callable $write): mixed
    {
        try {
            return DB::transaction($write);
        } catch (UniqueConstraintViolationException $e) {
            $field = in_array('code', $e->columns, true) ? 'code' : 'name';

            throw ValidationException::withMessages([$field => __('validation.unique', ['attribute' => __('validation.attributes.'.$field)])]);
        }
    }
}
