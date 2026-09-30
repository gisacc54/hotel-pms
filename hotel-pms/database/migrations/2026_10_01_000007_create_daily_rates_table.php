<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Per-date exceptions for a rate plan (the PRD's "Daily rate", FR-2.8, FR-3.3, FR-3.4): stored
 * only where a calendar edit or bulk update set a value; NULL means "use the plan's rules".
 * Rows whose values are all NULL are deleted. Dates are hotel-local nights.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('daily_rates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hotel_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('rate_plan_id');
            $table->date('date');
            $table->decimal('price', 15, 2)->nullable();
            $table->smallInteger('min_stay')->nullable();
            $table->smallInteger('max_stay')->nullable();
            $table->boolean('closed_to_arrival')->nullable();
            $table->boolean('closed_to_departure')->nullable();
            $table->boolean('stop_sell')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampsTz();

            $table->unique(['rate_plan_id', 'date']);
            $table->index(['hotel_id', 'date']);
            $table->foreign(['hotel_id', 'rate_plan_id'])->references(['hotel_id', 'id'])->on('rate_plans')->cascadeOnDelete();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE daily_rates
                ADD CONSTRAINT daily_rates_price_positive CHECK (price IS NULL OR price > 0),
                ADD CONSTRAINT daily_rates_stays CHECK (
                    (min_stay IS NULL OR min_stay BETWEEN 1 AND 365)
                    AND (max_stay IS NULL OR max_stay BETWEEN 1 AND 365)
                    AND (min_stay IS NULL OR max_stay IS NULL OR max_stay >= min_stay)
                ),
                ADD CONSTRAINT daily_rates_not_empty CHECK (
                    price IS NOT NULL OR min_stay IS NOT NULL OR max_stay IS NOT NULL
                    OR closed_to_arrival IS NOT NULL OR closed_to_departure IS NOT NULL OR stop_sell IS NOT NULL
                )
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_rates');
    }
};
