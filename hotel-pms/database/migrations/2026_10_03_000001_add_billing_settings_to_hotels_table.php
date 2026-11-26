<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Billing settings (FR-2.13, FR-2.14, FR-7.10):
 *
 * - an optional second currency with a manually set exchange rate: 1 unit of it = exchange_rate
 *   units of the main currency;
 * - the number formats of invoices, receipts and credit notes: {n} is the gapless number, {year}
 *   (optional) restarts the numbering every year;
 * - the footer printed on those documents;
 * - the most a receptionist may discount a bill without a manager, in percent of its charges.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            ALTER TABLE hotels
                ADD COLUMN second_currency char(3),
                ADD COLUMN exchange_rate numeric(18, 6),
                ADD COLUMN invoice_number_format varchar(40) NOT NULL DEFAULT 'INV-{year}-{n}',
                ADD COLUMN receipt_number_format varchar(40) NOT NULL DEFAULT 'RCT-{year}-{n}',
                ADD COLUMN credit_note_number_format varchar(40) NOT NULL DEFAULT 'CN-{year}-{n}',
                ADD COLUMN document_footer text,
                ADD COLUMN discount_limit_percent numeric(5, 2) NOT NULL DEFAULT 10,
                ADD CONSTRAINT hotels_second_currency CHECK (second_currency IS NULL OR (second_currency ~ '^[A-Z]{3}$' AND second_currency <> currency)),
                ADD CONSTRAINT hotels_exchange_rate CHECK ((second_currency IS NULL) = (exchange_rate IS NULL) AND (exchange_rate IS NULL OR exchange_rate > 0)),
                ADD CONSTRAINT hotels_number_formats CHECK (
                    position('{n}' in invoice_number_format) > 0
                    AND position('{n}' in receipt_number_format) > 0
                    AND position('{n}' in credit_note_number_format) > 0
                ),
                ADD CONSTRAINT hotels_discount_limit CHECK (discount_limit_percent BETWEEN 0 AND 100)
            SQL);
    }

    public function down(): void
    {
        DB::statement(<<<'SQL'
            ALTER TABLE hotels
                DROP COLUMN second_currency,
                DROP COLUMN exchange_rate,
                DROP COLUMN invoice_number_format,
                DROP COLUMN receipt_number_format,
                DROP COLUMN credit_note_number_format,
                DROP COLUMN document_footer,
                DROP COLUMN discount_limit_percent
            SQL);
    }
};
