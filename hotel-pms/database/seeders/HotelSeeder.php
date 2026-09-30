<?php

namespace Database\Seeders;

use App\Models\Hotel;
use Illuminate\Database\Seeder;

/**
 * The hotel (first run only), from config/pms.php (PMS_HOTEL_* in .env). Everything is editable
 * afterwards in Hotel settings. The Channex property is never linked here: only the M5 connect
 * flow does that.
 */
class HotelSeeder extends Seeder
{
    public function run(): void
    {
        if (Hotel::query()->exists()) {
            $this->command?->line('  Hotel already exists — skipped.');

            return;
        }

        $defaults = config('pms.default_hotel');

        Hotel::query()->create([
            'name' => $defaults['name'],
            'timezone' => $defaults['timezone'],
            'currency' => strtoupper($defaults['currency']),
            'locale' => $defaults['locale'],
            'check_in_time' => '14:00',
            'check_out_time' => '11:00',
            'session_timeout_minutes' => (int) config('pms.session_timeout.default'),
        ]);
    }
}
