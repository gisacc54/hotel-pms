<?php

namespace App\Events;

use App\Models\RatePlan;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A rate plan was created, updated or deleted (dispatched inside the saving transaction). In M5
 * the Channex module creates or renames it in Channex (IR-1.1, IR-1.2); nothing listens yet.
 */
class RatePlanChanged
{
    use Dispatchable;

    /**
     * @param  'created'|'updated'|'deleted'  $action
     * @param  list<string>  $changed  names of the changed attributes (updates)
     */
    public function __construct(
        public readonly RatePlan $ratePlan,
        public readonly string $action,
        public readonly array $changed = [],
    ) {}
}
