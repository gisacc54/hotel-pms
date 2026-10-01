<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Guest profiles (FR-6.1, FR-6.3, FR-6.4) and their identity documents (FR-6.2, FR-5.2).
 *
 * Document numbers are stored encrypted (NFR-10), with the last four characters for masked
 * display and an HMAC of the normalised number to find duplicates without decrypting. A merged
 * profile stays (merged_into_guest_id) so history keeps pointing somewhere.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE EXTENSION IF NOT EXISTS pg_trgm');

        Schema::create('guests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hotel_id')->constrained()->restrictOnDelete();
            $table->string('first_name', 100);
            $table->string('last_name', 100);
            $table->rawColumn('email', 'citext')->nullable();
            $table->string('phone', 32)->nullable();
            $table->string('phone_digits', 32)->nullable();
            $table->char('nationality', 2)->nullable();
            $table->char('country_code', 2)->nullable();
            $table->string('address')->nullable();
            $table->string('city', 100)->nullable();
            $table->date('date_of_birth')->nullable();
            $table->string('source', 10)->default('direct');
            $table->unsignedBigInteger('merged_into_guest_id')->nullable();
            $table->timestampTz('merged_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampsTz();

            $table->unique(['hotel_id', 'id']);
            $table->index(['hotel_id', 'email']);
            $table->index(['hotel_id', 'phone_digits']);
            $table->index(['hotel_id', 'last_name']);
            $table->foreign(['hotel_id', 'merged_into_guest_id'])->references(['hotel_id', 'id'])->on('guests')->restrictOnDelete();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE guests
                ADD CONSTRAINT guests_names_not_blank CHECK (length(btrim(first_name)) > 0 AND length(btrim(last_name)) > 0),
                ADD CONSTRAINT guests_source CHECK (source IN ('direct', 'channex')),
                ADD CONSTRAINT guests_countries CHECK (
                    (nationality IS NULL OR nationality ~ '^[A-Z]{2}$') AND (country_code IS NULL OR country_code ~ '^[A-Z]{2}$')
                ),
                ADD CONSTRAINT guests_not_merged_into_self CHECK (merged_into_guest_id IS NULL OR merged_into_guest_id <> id)
            SQL);

        DB::statement("CREATE INDEX guests_name_trgm ON guests USING gin ((lower(first_name || ' ' || last_name)) gin_trgm_ops)");

        Schema::create('guest_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hotel_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('guest_id');
            $table->string('type', 20);
            $table->text('number');
            $table->string('number_last4', 4);
            $table->char('number_hash', 64);
            $table->char('issuing_country', 2)->nullable();
            $table->date('expiry_date')->nullable();
            $table->timestampTz('verified_at')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampsTz();

            $table->unique(['hotel_id', 'id']);
            $table->index(['hotel_id', 'number_hash']);
            $table->index(['hotel_id', 'guest_id']);
            $table->foreign(['hotel_id', 'guest_id'])->references(['hotel_id', 'id'])->on('guests')->restrictOnDelete();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE guest_documents
                ADD CONSTRAINT guest_documents_type CHECK (type IN ('passport', 'national_id', 'driving_licence', 'residence_permit', 'other')),
                ADD CONSTRAINT guest_documents_country CHECK (issuing_country IS NULL OR issuing_country ~ '^[A-Z]{2}$')
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('guest_documents');
        Schema::dropIfExists('guests');
    }
};
