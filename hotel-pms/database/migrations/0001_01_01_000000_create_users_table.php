<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Staff accounts (FR-1.1 … FR-1.4). Users are never deleted, only deactivated.
 * - email is citext: logins and uniqueness are case-insensitive.
 * - roles is a JSON array of App\Enums\Role values (a staff member may hold several).
 * - password_changed_at NULL means the user has not chosen a password yet (pending
 *   invitation or admin-set temporary password).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hotel_id')->index()->constrained()->restrictOnDelete();
            $table->string('name');
            $table->rawColumn('email', 'citext')->unique();
            $table->timestampTz('email_verified_at')->nullable();
            $table->string('password');
            $table->jsonb('roles');
            $table->boolean('is_active')->default(true);
            $table->timestampTz('last_login_at')->nullable();
            $table->timestampTz('password_changed_at')->nullable();
            $table->rememberToken();
            $table->timestampsTz();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE users ADD CONSTRAINT users_roles_valid CHECK (
                jsonb_typeof(roles) = 'array'
                AND roles <> '[]'::jsonb
                AND roles <@ '["admin","manager","receptionist","housekeeping","accountant"]'::jsonb
            )
            SQL);
        DB::statement('CREATE INDEX users_roles_gin ON users USING gin (roles)');

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestampTz('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('users');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('sessions');
    }
};
