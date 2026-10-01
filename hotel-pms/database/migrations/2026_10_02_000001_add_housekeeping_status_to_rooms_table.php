<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Room status for check-in and check-out (FR-5.3, FR-5.4, FR-8.2): clean, dirty or inspected.
 * "Out of order" is not stored: a room blocked today is out of order (FR-3.5). The housekeeping
 * screens arrive with Milestone 6.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rooms', function (Blueprint $table) {
            $table->string('housekeeping_status', 12)->default('clean');
            $table->timestampTz('housekeeping_changed_at')->nullable();
            $table->foreignId('housekeeping_changed_by')->nullable()->constrained('users')->restrictOnDelete();
        });

        DB::statement("ALTER TABLE rooms ADD CONSTRAINT rooms_housekeeping_status CHECK (housekeeping_status IN ('clean', 'dirty', 'inspected'))");
    }

    public function down(): void
    {
        Schema::table('rooms', function (Blueprint $table) {
            $table->dropConstrainedForeignId('housekeeping_changed_by');
            $table->dropColumn(['housekeeping_status', 'housekeeping_changed_at']);
        });
    }
};
