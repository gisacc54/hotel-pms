<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Invoices and credit notes (FR-7.8, FR-7.9, FR-7.15): a numbered snapshot of one bill as it
 * stood when issued: who it is billed to, the hotel's details and tax number, the lines, the tax
 * breakdown, the payments and the balance. Append-only: a wrong invoice is cancelled by a credit
 * note (its own number, a reason, the negated amounts) and a new invoice is issued, the way
 * fiscal systems require. Each invoice can be credited once.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hotel_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('booking_id');
            $table->unsignedBigInteger('folio_id');
            $table->string('type', 15);
            $table->string('number', 40);
            $table->unsignedBigInteger('credit_for_id')->nullable();
            $table->text('reason')->nullable();
            $table->date('business_date');
            $table->char('currency', 3);
            $table->jsonb('bill_to');
            $table->jsonb('seller');
            $table->jsonb('lines');
            $table->jsonb('taxes');
            $table->jsonb('payments');
            $table->decimal('net', 15, 2);
            $table->decimal('tax_included', 15, 2);
            $table->decimal('tax_added', 15, 2);
            $table->decimal('total', 15, 2);
            $table->decimal('paid', 15, 2);
            $table->decimal('balance', 15, 2);
            $table->text('footer')->nullable();
            $table->foreignId('issued_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampsTz();

            $table->unique(['hotel_id', 'number']);
            $table->unique(['hotel_id', 'id']);
            $table->index(['hotel_id', 'booking_id']);
            $table->foreign(['hotel_id', 'booking_id'])->references(['hotel_id', 'id'])->on('bookings')->restrictOnDelete();
            $table->foreign(['booking_id', 'folio_id'])->references(['booking_id', 'id'])->on('folios')->restrictOnDelete();
            $table->foreign(['hotel_id', 'credit_for_id'])->references(['hotel_id', 'id'])->on('invoices')->restrictOnDelete();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE invoices
                ADD CONSTRAINT invoices_type CHECK (type IN ('invoice', 'credit_note')),
                ADD CONSTRAINT invoices_credit CHECK ((type = 'credit_note') = (credit_for_id IS NOT NULL)),
                ADD CONSTRAINT invoices_reason CHECK (type = 'invoice' OR reason IS NOT NULL),
                ADD CONSTRAINT invoices_currency CHECK (currency ~ '^[A-Z]{3}$')
            SQL);

        DB::statement('CREATE UNIQUE INDEX invoices_one_credit_note ON invoices (credit_for_id) WHERE credit_for_id IS NOT NULL');
        DB::statement('CREATE TRIGGER invoices_append_only BEFORE UPDATE OR DELETE ON invoices FOR EACH ROW EXECUTE FUNCTION pms_prevent_modification()');
    }

    public function down(): void
    {
        Schema::dropIfExists('invoices');
    }
};
