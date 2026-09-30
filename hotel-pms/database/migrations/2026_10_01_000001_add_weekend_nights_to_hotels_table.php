<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Weekend prices (FR-2.5) apply to the hotel's weekend nights: ISO weekdays of the night's date
 * (5 = Friday night, 6 = Saturday night by default).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            ALTER TABLE hotels
                ADD COLUMN weekend_nights jsonb NOT NULL DEFAULT '[5, 6]',
                ADD CONSTRAINT hotels_weekend_nights CHECK (
                    jsonb_typeof(weekend_nights) = 'array' AND weekend_nights <@ '[1, 2, 3, 4, 5, 6, 7]'::jsonb
                )
            SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE hotels DROP COLUMN weekend_nights');
    }
};
