<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cancellation policies (FR-2.9): free until X days before arrival (NULL = non-refundable),
 * then a fee of the first night, a percentage of the stay or a fixed amount (hotel currency).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cancellation_policies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hotel_id')->constrained()->restrictOnDelete();
            $table->rawColumn('name', 'citext');
            $table->text('description')->nullable();
            $table->smallInteger('free_until_days_before')->nullable();
            $table->string('fee_type', 20);
            $table->decimal('fee_percent', 7, 4)->nullable();
            $table->decimal('fee_amount', 15, 2)->nullable();
            $table->smallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();

            $table->unique(['hotel_id', 'name']);
            $table->unique(['hotel_id', 'id']);
        });

        DB::statement(<<<'SQL'
            ALTER TABLE cancellation_policies
                ADD CONSTRAINT cancellation_policies_fee_type CHECK (fee_type IN ('first_night', 'percent', 'fixed')),
                ADD CONSTRAINT cancellation_policies_fee_percent CHECK ((fee_type = 'percent') = (fee_percent IS NOT NULL) AND (fee_percent IS NULL OR (fee_percent > 0 AND fee_percent <= 100))),
                ADD CONSTRAINT cancellation_policies_fee_amount CHECK ((fee_type = 'fixed') = (fee_amount IS NOT NULL) AND (fee_amount IS NULL OR fee_amount > 0)),
                ADD CONSTRAINT cancellation_policies_days CHECK (free_until_days_before IS NULL OR free_until_days_before BETWEEN 0 AND 365),
                ADD CONSTRAINT cancellation_policies_name_not_blank CHECK (length(btrim(name::text)) > 0)
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('cancellation_policies');
    }
};
