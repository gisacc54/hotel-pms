<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Seasons (FR-2.5): hotel-wide named ranges of nights with their own price per rate plan. Active
 * seasons never overlap (exclusion constraint on the generated `nights` range), so every night
 * has at most one season.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rate_seasons', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hotel_id')->constrained()->restrictOnDelete();
            $table->rawColumn('name', 'citext');
            $table->date('first_night');
            $table->date('last_night');
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();

            $table->unique(['hotel_id', 'name']);
            $table->unique(['hotel_id', 'id']);
        });

        DB::statement(<<<'SQL'
            ALTER TABLE rate_seasons
                ADD COLUMN nights daterange GENERATED ALWAYS AS (daterange(first_night, last_night + 1, '[)')) STORED,
                ADD CONSTRAINT rate_seasons_nights CHECK (last_night >= first_night),
                ADD CONSTRAINT rate_seasons_name_not_blank CHECK (length(btrim(name::text)) > 0),
                ADD CONSTRAINT rate_seasons_no_overlap EXCLUDE USING gist (hotel_id WITH =, nights WITH &&) WHERE (is_active)
            SQL);

        Schema::create('rate_season_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hotel_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('rate_season_id');
            $table->unsignedBigInteger('rate_plan_id');
            $table->decimal('price', 15, 2);
            $table->decimal('weekend_price', 15, 2)->nullable();
            $table->timestampsTz();

            $table->unique(['rate_season_id', 'rate_plan_id']);
            $table->index(['hotel_id', 'rate_plan_id']);
            $table->foreign(['hotel_id', 'rate_season_id'])->references(['hotel_id', 'id'])->on('rate_seasons')->cascadeOnDelete();
            $table->foreign(['hotel_id', 'rate_plan_id'])->references(['hotel_id', 'id'])->on('rate_plans')->cascadeOnDelete();
        });

        DB::statement('ALTER TABLE rate_season_prices ADD CONSTRAINT rate_season_prices_positive CHECK (price > 0 AND (weekend_price IS NULL OR weekend_price > 0))');
    }

    public function down(): void
    {
        Schema::dropIfExists('rate_season_prices');
        Schema::dropIfExists('rate_seasons');
    }
};
