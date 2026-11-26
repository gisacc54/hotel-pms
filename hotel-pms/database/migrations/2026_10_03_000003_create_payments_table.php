<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Payments (FR-7.3, FR-7.4, FR-7.9, FR-7.11, FR-7.13): an append-only ledger per bill.
 *
 * - payment: money received (amount > 0), with a receipt number;
 * - refund: money given back against a payment (amount < 0), with a receipt number and reason;
 * - reversal: a correction that cancels a payment or refund entirely (the negated amount), with a
 *   reason. Rows are never changed or deleted, so each day's takings stay as they were.
 *
 * `amount` is in the currency received (the main or the second currency); `hotel_amount` is the
 * same value in the main currency at the recorded exchange rate (1 for the main currency). The
 * method's name and type are copied, so reports keep them if the method is renamed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hotel_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('booking_id');
            $table->unsignedBigInteger('folio_id');
            $table->string('kind', 10);
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->unsignedBigInteger('payment_method_id');
            $table->string('method_name');
            $table->string('method_type', 20);
            $table->char('currency', 3);
            $table->decimal('amount', 15, 2);
            $table->decimal('exchange_rate', 18, 6)->default(1);
            $table->decimal('hotel_amount', 15, 2);
            $table->string('reference', 100)->nullable();
            $table->text('reason')->nullable();
            $table->boolean('is_deposit')->default(false);
            $table->boolean('is_vcc')->default(false);
            $table->string('receipt_number', 40)->nullable();
            $table->date('business_date');
            $table->foreignId('received_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampsTz();

            $table->unique(['hotel_id', 'id']);
            $table->unique(['hotel_id', 'receipt_number']);
            $table->index(['hotel_id', 'booking_id']);
            $table->index(['hotel_id', 'business_date']);
            $table->foreign(['hotel_id', 'booking_id'])->references(['hotel_id', 'id'])->on('bookings')->restrictOnDelete();
            $table->foreign(['booking_id', 'folio_id'])->references(['booking_id', 'id'])->on('folios')->restrictOnDelete();
            $table->foreign(['hotel_id', 'payment_method_id'])->references(['hotel_id', 'id'])->on('payment_methods')->restrictOnDelete();
            $table->foreign(['hotel_id', 'parent_id'])->references(['hotel_id', 'id'])->on('payments')->restrictOnDelete();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE payments
                ADD CONSTRAINT payments_kind CHECK (kind IN ('payment', 'refund', 'reversal')),
                ADD CONSTRAINT payments_parent CHECK ((kind = 'payment') = (parent_id IS NULL)),
                ADD CONSTRAINT payments_sign CHECK (
                    (kind = 'payment' AND amount > 0)
                    OR (kind = 'refund' AND amount < 0)
                    OR (kind = 'reversal' AND amount <> 0)
                ),
                ADD CONSTRAINT payments_reason CHECK (kind = 'payment' OR reason IS NOT NULL),
                ADD CONSTRAINT payments_receipt CHECK ((kind = 'reversal') = (receipt_number IS NULL)),
                ADD CONSTRAINT payments_exchange_rate CHECK (exchange_rate > 0),
                ADD CONSTRAINT payments_currency CHECK (currency ~ '^[A-Z]{3}$'),
                ADD CONSTRAINT payments_method_type CHECK (method_type IN ('cash', 'card', 'mobile_money', 'bank_transfer', 'other'))
            SQL);

        DB::statement("CREATE UNIQUE INDEX payments_one_reversal ON payments (parent_id) WHERE kind = 'reversal'");
        DB::statement('CREATE TRIGGER payments_append_only BEFORE UPDATE OR DELETE ON payments FOR EACH ROW EXECUTE FUNCTION pms_prevent_modification()');
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
