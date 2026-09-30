<?php

namespace Database\Seeders;

use App\Models\Hotel;
use Illuminate\Database\Seeder;

/**
 * Sample room types for local development only (DatabaseSeeder calls it in the local environment).
 */
class DemoRoomTypesSeeder extends Seeder
{
    public function run(): void
    {
        $hotel = Hotel::query()->oldest('id')->first();

        if ($hotel === null || $hotel->roomTypes()->withoutGlobalScopes()->exists()) {
            return;
        }

        $hotel->roomTypes()->createMany([
            ['name' => 'Standard Double', 'code' => 'DBL', 'max_adults' => 2, 'max_children' => 1, 'max_infants' => 1, 'bed_setup' => '1 double bed', 'sort_order' => 1],
            ['name' => 'Standard Twin', 'code' => 'TWN', 'max_adults' => 2, 'max_children' => 0, 'max_infants' => 1, 'bed_setup' => '2 single beds', 'sort_order' => 2],
            ['name' => 'Family Room', 'code' => 'FAM', 'max_adults' => 4, 'max_children' => 2, 'max_infants' => 1, 'bed_setup' => '1 double bed + 2 single beds', 'sort_order' => 3],
        ]);
    }
}
