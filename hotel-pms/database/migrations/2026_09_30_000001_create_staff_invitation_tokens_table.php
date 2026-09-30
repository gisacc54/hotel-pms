<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tokens for the `invites` password broker (staff invitations, 72 hours, FR-1.3).
 * Kept apart from password_reset_tokens because clearing expired reset tokens (60 minutes)
 * works on the whole table and would delete pending invitations.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('staff_invitation_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestampTz('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_invitation_tokens');
    }
};
