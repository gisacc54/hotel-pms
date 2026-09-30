<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Activity log (FR-1.7): who changed what, when. Append-only: a row trigger rejects UPDATE and
 * DELETE (rule 6). `event` is a translation key (e.g. "room_type.updated"), never English text.
 * causer_type says whether a staff user, the system (scheduler/queue) or Channex caused it.
 * batch_id groups the entries of one bulk action.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hotel_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('causer_type', 16);
            $table->string('event', 64);
            $table->string('subject_type', 64)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('subject_label')->nullable();
            $table->jsonb('old_values')->nullable();
            $table->jsonb('new_values')->nullable();
            $table->jsonb('properties')->nullable();
            $table->ipAddress('ip_address')->nullable();
            $table->string('user_agent', 512)->nullable();
            $table->uuid('request_id')->nullable();
            $table->uuid('batch_id')->nullable();
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['hotel_id', 'created_at']);
            $table->index(['hotel_id', 'subject_type', 'subject_id']);
            $table->index(['hotel_id', 'user_id', 'created_at']);
        });

        DB::statement(<<<'SQL'
            ALTER TABLE activity_logs
                ADD CONSTRAINT activity_logs_subject_pair CHECK ((subject_type IS NULL) = (subject_id IS NULL)),
                ADD CONSTRAINT activity_logs_causer_type CHECK (causer_type IN ('user', 'system', 'channex'))
            SQL);

        DB::statement(<<<'SQL'
            CREATE TRIGGER activity_logs_append_only
                BEFORE UPDATE OR DELETE ON activity_logs
                FOR EACH ROW EXECUTE FUNCTION pms_prevent_modification()
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_logs');
    }
};
