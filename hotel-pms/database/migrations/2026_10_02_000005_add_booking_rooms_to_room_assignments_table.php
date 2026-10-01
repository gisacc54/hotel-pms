<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Guest stays join room_assignments (rule 8): a booking room holds a room for one or more
 * segments of its stay (a room move closes one segment and opens the next). The existing
 * exclusion constraint now also stops two stays, or a stay and a block, overlapping in a room.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('room_assignments', function (Blueprint $table) {
            $table->unsignedBigInteger('booking_room_id')->nullable()->after('room_block_id');
            $table->index(['hotel_id', 'booking_room_id']);
            $table->foreign(['hotel_id', 'booking_room_id'])->references(['hotel_id', 'id'])->on('booking_rooms')->restrictOnDelete();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE room_assignments
                DROP CONSTRAINT room_assignments_block_link,
                ADD CONSTRAINT room_assignments_link CHECK (
                    (kind = 'block') = (room_block_id IS NOT NULL) AND (kind = 'booking') = (booking_room_id IS NOT NULL)
                )
            SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE room_assignments DROP CONSTRAINT room_assignments_link');

        Schema::table('room_assignments', function (Blueprint $table) {
            $table->dropForeign(['hotel_id', 'booking_room_id']);
            $table->dropColumn('booking_room_id');
        });

        DB::statement("ALTER TABLE room_assignments ADD CONSTRAINT room_assignments_block_link CHECK ((kind = 'block') = (room_block_id IS NOT NULL))");
    }
};
