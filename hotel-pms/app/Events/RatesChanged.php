<?php

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Prices or restrictions may have changed for these rate plans over these nights (calendar
 * edits, bulk updates, plan rules, seasons, weekend nights). Derived plans of a changed plan
 * are included. Dispatched inside the saving transaction for the Channex sync queue (M5).
 */
class RatesChanged
{
    use Dispatchable;

    /**
     * @param  list<int>  $ratePlanIds
     * @param  string  $from  first night (Y-m-d, hotel calendar)
     * @param  string  $to  last night (Y-m-d)
     */
    public function __construct(
        public readonly int $hotelId,
        public readonly array $ratePlanIds,
        public readonly string $from,
        public readonly string $to,
        public readonly string $reason,
    ) {}
}
