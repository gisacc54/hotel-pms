<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Hotel setup lists: taxes and levies (FR-2.10), extras (FR-2.11) and payment methods
 * (FR-2.12). Amounts are in the hotel currency.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('taxes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hotel_id')->constrained()->restrictOnDelete();
            $table->rawColumn('name', 'citext');
            $table->string('calculation', 10);
            $table->decimal('rate', 7, 4)->nullable();
            $table->decimal('amount', 15, 2)->nullable();
            $table->string('basis', 20)->nullable();
            $table->boolean('is_inclusive')->default(false);
            $table->boolean('applies_to_rooms')->default(true);
            $table->boolean('applies_to_extras')->default(false);
            $table->smallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();

            $table->unique(['hotel_id', 'name']);
            $table->unique(['hotel_id', 'id']);
        });

        DB::statement(<<<'SQL'
            ALTER TABLE taxes
                ADD CONSTRAINT taxes_calculation CHECK (calculation IN ('percent', 'fixed')),
                ADD CONSTRAINT taxes_percent CHECK ((calculation = 'percent') = (rate IS NOT NULL) AND (rate IS NULL OR (rate > 0 AND rate <= 100))),
                ADD CONSTRAINT taxes_fixed CHECK (
                    (calculation = 'fixed') = (amount IS NOT NULL)
                    AND (calculation = 'fixed') = (basis IS NOT NULL)
                    AND (amount IS NULL OR amount > 0)
                    AND (basis IS NULL OR basis IN ('per_night', 'per_stay', 'per_person_night', 'per_person_stay'))
                ),
                ADD CONSTRAINT taxes_extras_percent_only CHECK (NOT applies_to_extras OR calculation = 'percent'),
                ADD CONSTRAINT taxes_applies_somewhere CHECK (applies_to_rooms OR applies_to_extras),
                ADD CONSTRAINT taxes_name_not_blank CHECK (length(btrim(name::text)) > 0)
            SQL);

        Schema::create('extras', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hotel_id')->constrained()->restrictOnDelete();
            $table->rawColumn('name', 'citext');
            $table->text('description')->nullable();
            $table->decimal('price', 15, 2);
            $table->string('pricing_mode', 20);
            $table->smallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();

            $table->unique(['hotel_id', 'name']);
            $table->unique(['hotel_id', 'id']);
        });

        DB::statement(<<<'SQL'
            ALTER TABLE extras
                ADD CONSTRAINT extras_price CHECK (price >= 0),
                ADD CONSTRAINT extras_pricing_mode CHECK (pricing_mode IN ('per_stay', 'per_night', 'per_person', 'per_person_night')),
                ADD CONSTRAINT extras_name_not_blank CHECK (length(btrim(name::text)) > 0)
            SQL);

        Schema::create('payment_methods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hotel_id')->constrained()->restrictOnDelete();
            $table->rawColumn('name', 'citext');
            $table->string('type', 20);
            $table->smallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();

            $table->unique(['hotel_id', 'name']);
            $table->unique(['hotel_id', 'id']);
        });

        DB::statement(<<<'SQL'
            ALTER TABLE payment_methods
                ADD CONSTRAINT payment_methods_type CHECK (type IN ('cash', 'card', 'mobile_money', 'bank_transfer', 'other')),
                ADD CONSTRAINT payment_methods_name_not_blank CHECK (length(btrim(name::text)) > 0)
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_methods');
        Schema::dropIfExists('extras');
        Schema::dropIfExists('taxes');
    }
};
