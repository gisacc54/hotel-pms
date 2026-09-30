<?php

namespace App\Services\Inventory;

use RuntimeException;

/**
 * A change would leave a room type with fewer free rooms than it has sold (rule 8). The whole
 * change is rolled back.
 */
final class NoAvailability extends RuntimeException
{
    /**
     * @param  array<int, list<string>>  $nights  room type id => nights (Y-m-d)
     */
    public function __construct(public readonly array $nights)
    {
        parent::__construct(__('inventory.no_availability', ['nights' => implode(', ', array_unique(array_merge(...array_values($nights))))]));
    }
}
