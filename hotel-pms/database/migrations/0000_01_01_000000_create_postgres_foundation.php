<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * PostgreSQL building blocks shared by later migrations.
 *
 * - btree_gist: the M3 exclusion constraint that stops two overlapping stays in one room (rule 8).
 * - citext: case-insensitive emails and names without normalisation code.
 * - pms_prevent_modification(): row trigger function that makes a table append-only (activity log
 *   now; payments, folio lines and invoices in M4, rule 6). A future retention command may set the
 *   transaction-local `app.allow_immutable_write = 'on'` (and log it); nothing else can bypass it.
 *   Row triggers never fire on TRUNCATE, so test truncation keeps working.
 *
 * `migrate:fresh` never drops functions or extensions, hence OR REPLACE / IF NOT EXISTS.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE EXTENSION IF NOT EXISTS btree_gist');
        DB::statement('CREATE EXTENSION IF NOT EXISTS citext');

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION pms_prevent_modification() RETURNS trigger
            LANGUAGE plpgsql AS $$
            BEGIN
                IF current_setting('app.allow_immutable_write', true) = 'on' THEN
                    IF TG_OP = 'DELETE' THEN
                        RETURN OLD;
                    END IF;

                    RETURN NEW;
                END IF;

                RAISE EXCEPTION '% on % is not allowed: the table is append-only', TG_OP, TG_TABLE_NAME
                    USING ERRCODE = 'restrict_violation';
            END;
            $$;
            SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP FUNCTION IF EXISTS pms_prevent_modification()');
    }
};
