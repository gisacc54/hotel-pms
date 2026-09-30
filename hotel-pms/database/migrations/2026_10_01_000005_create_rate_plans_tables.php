<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Rate plans (FR-2.4–2.9): one PMS rate plan = one room type = one Channex rate plan (M5).
 *
 * A plan has its own prices (base, optional weekend price) or is derived from another plan of
 * the same room type (FR-2.7): the composite foreign key on (hotel_id, room_type_id,
 * parent_rate_plan_id) makes a cross-room-type or cross-hotel parent impossible. Default
 * restrictions apply on every date without a daily override (FR-2.8). Prices are in the hotel
 * currency, which locks once prices exist. Occupancy options (FR-2.6) give per-room-type-adults
 * prices relative to the primary occupancy.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rate_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hotel_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('room_type_id');
            $table->rawColumn('name', 'citext');
            $table->string('code', 10);
            $table->string('meal_plan', 20)->default('room_only');
            $table->unsignedBigInteger('cancellation_policy_id')->nullable();
            $table->string('pricing_mode', 20)->default('per_room');
            $table->decimal('base_price', 15, 2)->nullable();
            $table->decimal('weekend_price', 15, 2)->nullable();
            $table->unsignedBigInteger('parent_rate_plan_id')->nullable();
            $table->string('derived_adjust_type', 10)->nullable();
            $table->decimal('derived_adjust_value', 15, 4)->nullable();
            $table->boolean('inherits_restrictions')->default(true);
            $table->smallInteger('default_min_stay')->default(1);
            $table->smallInteger('default_max_stay')->nullable();
            $table->boolean('default_closed_to_arrival')->default(false);
            $table->boolean('default_closed_to_departure')->default(false);
            $table->boolean('default_stop_sell')->default(false);
            $table->boolean('sell_on_channels')->default(true);
            $table->smallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->uuid('channex_rate_plan_id')->nullable()->unique();
            $table->timestampsTz();

            $table->unique(['hotel_id', 'id']);
            $table->unique(['hotel_id', 'room_type_id', 'id']);
            $table->unique(['hotel_id', 'room_type_id', 'name']);
            $table->unique(['hotel_id', 'room_type_id', 'code']);
            $table->foreign(['hotel_id', 'room_type_id'])->references(['hotel_id', 'id'])->on('room_types')->restrictOnDelete();
            $table->foreign(['hotel_id', 'cancellation_policy_id'])->references(['hotel_id', 'id'])->on('cancellation_policies')->restrictOnDelete();
            $table->foreign(['hotel_id', 'room_type_id', 'parent_rate_plan_id'])->references(['hotel_id', 'room_type_id', 'id'])->on('rate_plans')->restrictOnDelete();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE rate_plans
                ADD CONSTRAINT rate_plans_code_format CHECK (code ~ '^[A-Z0-9][A-Z0-9_-]{0,9}$'),
                ADD CONSTRAINT rate_plans_name_not_blank CHECK (length(btrim(name::text)) > 0),
                ADD CONSTRAINT rate_plans_meal_plan CHECK (meal_plan IN ('room_only', 'breakfast', 'half_board', 'full_board', 'all_inclusive')),
                ADD CONSTRAINT rate_plans_pricing_mode CHECK (pricing_mode IN ('per_room', 'per_occupancy')),
                ADD CONSTRAINT rate_plans_own_price_or_parent CHECK ((parent_rate_plan_id IS NULL) = (base_price IS NOT NULL)),
                ADD CONSTRAINT rate_plans_derivation CHECK (
                    (parent_rate_plan_id IS NULL) = (derived_adjust_type IS NULL)
                    AND (derived_adjust_type IS NULL) = (derived_adjust_value IS NULL)
                    AND (derived_adjust_type IS NULL OR derived_adjust_type IN ('percent', 'amount'))
                    AND (parent_rate_plan_id IS NULL OR parent_rate_plan_id <> id)
                ),
                ADD CONSTRAINT rate_plans_prices_positive CHECK ((base_price IS NULL OR base_price > 0) AND (weekend_price IS NULL OR weekend_price > 0)),
                ADD CONSTRAINT rate_plans_weekend_needs_own_price CHECK (weekend_price IS NULL OR base_price IS NOT NULL),
                ADD CONSTRAINT rate_plans_stays CHECK (
                    default_min_stay BETWEEN 1 AND 365
                    AND (default_max_stay IS NULL OR default_max_stay BETWEEN default_min_stay AND 365)
                )
            SQL);

        Schema::create('rate_plan_occupancy_options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hotel_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('rate_plan_id');
            $table->smallInteger('adults');
            $table->boolean('is_primary')->default(false);
            $table->string('adjust_type', 10)->nullable();
            $table->decimal('adjust_value', 15, 4)->nullable();
            $table->timestampsTz();

            $table->unique(['rate_plan_id', 'adults']);
            $table->index(['hotel_id', 'rate_plan_id']);
            $table->foreign(['hotel_id', 'rate_plan_id'])->references(['hotel_id', 'id'])->on('rate_plans')->cascadeOnDelete();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE rate_plan_occupancy_options
                ADD CONSTRAINT rate_plan_occupancy_options_adults CHECK (adults BETWEEN 1 AND 18),
                ADD CONSTRAINT rate_plan_occupancy_options_adjustment CHECK (
                    (adjust_type IS NULL) = (adjust_value IS NULL)
                    AND (adjust_type IS NULL OR adjust_type IN ('percent', 'amount'))
                    AND (NOT is_primary OR adjust_type IS NULL)
                )
            SQL);

        DB::statement('CREATE UNIQUE INDEX rate_plan_occupancy_options_one_primary ON rate_plan_occupancy_options (rate_plan_id) WHERE is_primary');
    }

    public function down(): void
    {
        Schema::dropIfExists('rate_plan_occupancy_options');
        Schema::dropIfExists('rate_plans');
    }
};
