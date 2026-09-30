<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Room blocks (FR-3.5) and room assignments (rule 8).
 *
 * A block takes one or more rooms out of sale for a range of nights. Each blocked room gets a
 * row in room_assignments; guest stays join that table in M3, so one exclusion constraint stops
 * two blocks, two stays or a block and a stay from overlapping in the same room, even if the
 * application code fails. Released rows stay for history (released_at) and no longer count.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('room_blocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hotel_id')->constrained()->restrictOnDelete();
            $table->string('reason');
            $table->text('notes')->nullable();
            $table->date('first_night');
            $table->date('last_night');
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('released_at')->nullable();
            $table->foreignId('released_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('release_reason')->nullable();
            $table->timestampsTz();

            $table->unique(['hotel_id', 'id']);
            $table->index(['hotel_id', 'first_night']);
        });

        DB::statement(<<<'SQL'
            ALTER TABLE room_blocks
                ADD CONSTRAINT room_blocks_nights CHECK (last_night >= first_night),
                ADD CONSTRAINT room_blocks_reason_not_blank CHECK (length(btrim(reason)) > 0)
            SQL);

        Schema::create('room_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hotel_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('room_id');
            $table->string('kind', 10);
            $table->unsignedBigInteger('room_block_id')->nullable();
            $table->rawColumn('stay', 'daterange');
            $table->timestampTz('released_at')->nullable();
            $table->string('release_reason')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampsTz();

            $table->index(['hotel_id', 'room_block_id']);
            $table->foreign(['hotel_id', 'room_id'])->references(['hotel_id', 'id'])->on('rooms')->restrictOnDelete();
            $table->foreign(['hotel_id', 'room_block_id'])->references(['hotel_id', 'id'])->on('room_blocks')->restrictOnDelete();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE room_assignments
                ADD CONSTRAINT room_assignments_kind CHECK (kind IN ('block', 'booking')),
                ADD CONSTRAINT room_assignments_block_link CHECK ((kind = 'block') = (room_block_id IS NOT NULL)),
                ADD CONSTRAINT room_assignments_stay_bounded CHECK (NOT isempty(stay) AND NOT lower_inf(stay) AND NOT upper_inf(stay)),
                ADD CONSTRAINT room_assignments_no_overlap EXCLUDE USING gist (room_id WITH =, stay WITH &&) WHERE (released_at IS NULL)
            SQL);

        DB::statement('CREATE INDEX room_assignments_hotel_stay ON room_assignments USING gist (hotel_id, stay) WHERE released_at IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('room_assignments');
        Schema::dropIfExists('room_blocks');
    }
};
