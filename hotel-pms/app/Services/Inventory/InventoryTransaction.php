<?php

namespace App\Services\Inventory;

use App\Events\AvailabilityChanged;
use App\Models\RoomType;
use App\Support\Hotel\CurrentHotel;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Every change to inventory (rooms, blocks; bookings from M3) runs through here (rule 8):
 *
 * 1. a transaction that waits at most 5 s for locks (then InventoryBusy: nothing saved, try again);
 * 2. the affected room_types rows locked FOR UPDATE in ascending id order (one global order,
 *    so two changes can never deadlock and never both take the last room);
 * 3. availability read before and after the change: a change that leaves any night below 0 and
 *    lower than before is refused with NoAvailability and rolled back;
 * 4. AvailabilityChanged dispatched inside the transaction (the Channex hook for M5).
 *
 * The exclusion constraint on room_assignments stays as the database backstop.
 */
final class InventoryTransaction
{
    public function __construct(
        private readonly AvailabilityService $availability,
        private readonly CurrentHotel $currentHotel,
    ) {}

    /**
     * @template TResult
     *
     * @param  list<int>  $roomTypeIds  every room type whose availability the change can affect
     * @param  callable(): TResult  $change
     * @return TResult
     *
     * @throws NoAvailability
     * @throws InventoryBusy when another change holds the room types for more than 5 seconds
     */
    public function run(array $roomTypeIds, CarbonImmutable $from, CarbonImmutable $to, string $reason, callable $change): mixed
    {
        $typeIds = array_values(array_unique(array_map('intval', $roomTypeIds)));
        sort($typeIds);

        try {
            return $this->transaction($typeIds, $from, $to, $reason, $change);
        } catch (QueryException $e) {
            throw InventoryBusy::causedBy($e) ? InventoryBusy::make($e) : $e;
        }
    }

    /**
     * @template TResult
     *
     * @param  list<int>  $typeIds
     * @param  callable(): TResult  $change
     * @return TResult
     */
    private function transaction(array $typeIds, CarbonImmutable $from, CarbonImmutable $to, string $reason, callable $change): mixed
    {
        return DB::transaction(function () use ($typeIds, $from, $to, $reason, $change): mixed {
            DB::statement("SET LOCAL lock_timeout = '5s'");

            RoomType::query()->whereKey($typeIds)->orderBy('id')->lockForUpdate()->pluck('id');

            $before = $this->availability->forRange($from, $to, $typeIds);
            $result = $change();
            $after = $this->availability->forRange($from, $to, $typeIds);

            $violations = [];

            foreach ($after as $typeId => $nights) {
                foreach ($nights as $night => $cell) {
                    if ($cell['available'] < 0 && $cell['available'] < ($before[$typeId][$night]['available'] ?? 0)) {
                        $violations[$typeId][] = $night;
                    }
                }
            }

            if ($violations !== []) {
                throw new NoAvailability($violations);
            }

            AvailabilityChanged::dispatch($this->currentHotel->id(), $typeIds, $from->toDateString(), $to->toDateString(), $reason);

            return $result;
        }, 3);
    }
}
