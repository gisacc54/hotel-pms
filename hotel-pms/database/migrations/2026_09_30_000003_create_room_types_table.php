<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Room types (FR-2.2). There is deliberately no room count or availability column: the count is
 * derived from active rooms (M2) and availability is always calculated (rule 1).
 * Occupancy limits follow Channex (1–18 adults; occ_children/occ_infants required).
 * (hotel_id, id) is unique so M2 child tables can use composite foreign keys that make
 * cross-hotel references impossible.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('room_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hotel_id')->constrained()->restrictOnDelete();
            $table->rawColumn('name', 'citext');
            $table->string('code', 10);
            $table->text('description')->nullable();
            $table->smallInteger('max_adults')->default(2);
            $table->smallInteger('max_children')->default(0);
            $table->smallInteger('max_infants')->default(0);
            $table->string('bed_setup')->nullable();
            $table->smallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->uuid('channex_room_type_id')->nullable()->unique();
            $table->timestampsTz();

            $table->unique(['hotel_id', 'code']);
            $table->unique(['hotel_id', 'name']);
            $table->unique(['hotel_id', 'id']);
        });

        DB::statement(<<<'SQL'
            ALTER TABLE room_types
                ADD CONSTRAINT room_types_code_format CHECK (code ~ '^[A-Z0-9][A-Z0-9_-]{0,9}$'),
                ADD CONSTRAINT room_types_occupancy CHECK (
                    max_adults BETWEEN 1 AND 18 AND max_children BETWEEN 0 AND 18 AND max_infants BETWEEN 0 AND 18
                ),
                ADD CONSTRAINT room_types_name_not_blank CHECK (length(btrim(name::text)) > 0)
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('room_types');
    }
};
