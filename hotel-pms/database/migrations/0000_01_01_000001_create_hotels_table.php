<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The tenant root (rule 2): every other domain table references hotels.id.
 * Address fields match what Channex needs for a property (IR-1.1); phone and postal
 * code are limited to 32 characters like Channex's. Timestamps are timestamptz (rule 4).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hotels', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('phone', 32)->nullable();
            $table->string('address')->nullable();
            $table->string('city', 100)->nullable();
            $table->string('state_region', 100)->nullable();
            $table->string('postal_code', 32)->nullable();
            $table->char('country_code', 2)->nullable();
            $table->string('website')->nullable();
            $table->string('logo_path')->nullable();
            $table->string('timezone', 64);
            $table->char('currency', 3);
            $table->string('locale', 10)->default('en-GB');
            $table->time('check_in_time')->default('14:00:00');
            $table->time('check_out_time')->default('11:00:00');
            $table->string('tax_number', 64)->nullable();
            $table->smallInteger('session_timeout_minutes')->default(30);
            $table->uuid('channex_property_id')->nullable()->unique();
            $table->timestampsTz();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE hotels
                ADD CONSTRAINT hotels_currency_format CHECK (currency ~ '^[A-Z]{3}$'),
                ADD CONSTRAINT hotels_country_format CHECK (country_code IS NULL OR country_code ~ '^[A-Z]{2}$'),
                ADD CONSTRAINT hotels_session_timeout_range CHECK (session_timeout_minutes BETWEEN 5 AND 1440)
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('hotels');
    }
};
