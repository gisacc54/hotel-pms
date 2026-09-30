<?php

namespace Tests\Fixtures\Jobs;

use App\Support\Hotel\CurrentHotel;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

/**
 * Test fixture: records which hotel was current while the job ran.
 */
class RecordsHotelContext implements ShouldQueue
{
    use Queueable;

    public function handle(CurrentHotel $currentHotel): void
    {
        Cache::put('recorded_hotel_id', $currentHotel->check() ? $currentHotel->id() : 'none');
    }
}
