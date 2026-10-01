<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    // Seeding writes no activity log entries (model events are off), so seeders set hotel_id themselves.
    use WithoutModelEvents;

    public function run(): void
    {
        $this->call([
            HotelSeeder::class,
            AdminUserSeeder::class,
            PaymentMethodSeeder::class,
        ]);

        if (app()->isLocal()) {
            $this->call([DemoRoomTypesSeeder::class, DemoRatesSeeder::class, DemoBookingsSeeder::class]);
        }
    }
}
