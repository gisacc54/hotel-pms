<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Rooms (FR-2.3). A room type's room count is its number of active rooms; availability is
 * always calculated from rooms, blocks and (M3) bookings (rule 1). The composite foreign key
 * keeps a room inside its own hotel's room types. Housekeeping status arrives with M6.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rooms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hotel_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('room_type_id');
            $table->rawColumn('number', 'citext');
            $table->string('floor', 20)->nullable();
            $table->text('notes')->nullable();
            $table->smallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();

            $table->unique(['hotel_id', 'number']);
            $table->unique(['hotel_id', 'id']);
            $table->index(['hotel_id', 'room_type_id']);
            $table->foreign(['hotel_id', 'room_type_id'])->references(['hotel_id', 'id'])->on('room_types')->restrictOnDelete();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE rooms
                ADD CONSTRAINT rooms_number_format CHECK (length(btrim(number::text)) BETWEEN 1 AND 20 AND number::text = btrim(number::text))
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('rooms');
    }
};
