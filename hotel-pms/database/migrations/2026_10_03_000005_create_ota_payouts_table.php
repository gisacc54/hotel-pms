<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * OTA money (FR-7.5–7.7, FR-7.14). Bookings get the OTA's commission and payment type (Channex
 * `ota_commission` and `payment_type`, filled by the Channex module from Milestone 5). When the
 * OTA collects the guest's payment, it later pays the hotel out: ota_payouts records what reached
 * the bank, append-only like payments (a mistake is cancelled by a reversal with a reason).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            ALTER TABLE bookings
                ADD COLUMN ota_commission numeric(15, 2),
                ADD COLUMN payment_type varchar(30),
                ADD CONSTRAINT bookings_ota_commission CHECK (ota_commission IS NULL OR ota_commission >= 0)
            SQL);

        Schema::create('ota_payouts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hotel_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('booking_id');
            $table->string('kind', 10);
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->decimal('amount', 15, 2);
            $table->char('currency', 3);
            $table->date('received_on');
            $table->string('reference', 100)->nullable();
            $table->text('reason')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampsTz();

            $table->unique(['hotel_id', 'id']);
            $table->index(['hotel_id', 'booking_id']);
            $table->foreign(['hotel_id', 'booking_id'])->references(['hotel_id', 'id'])->on('bookings')->restrictOnDelete();
            $table->foreign(['hotel_id', 'parent_id'])->references(['hotel_id', 'id'])->on('ota_payouts')->restrictOnDelete();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE ota_payouts
                ADD CONSTRAINT ota_payouts_kind CHECK (kind IN ('payout', 'reversal')),
                ADD CONSTRAINT ota_payouts_parent CHECK ((kind = 'payout') = (parent_id IS NULL)),
                ADD CONSTRAINT ota_payouts_sign CHECK ((kind = 'payout' AND amount > 0) OR (kind = 'reversal' AND amount < 0)),
                ADD CONSTRAINT ota_payouts_reason CHECK (kind = 'payout' OR reason IS NOT NULL),
                ADD CONSTRAINT ota_payouts_currency CHECK (currency ~ '^[A-Z]{3}$')
            SQL);

        DB::statement("CREATE UNIQUE INDEX ota_payouts_one_reversal ON ota_payouts (parent_id) WHERE kind = 'reversal'");
        DB::statement('CREATE TRIGGER ota_payouts_append_only BEFORE UPDATE OR DELETE ON ota_payouts FOR EACH ROW EXECUTE FUNCTION pms_prevent_modification()');
    }

    public function down(): void
    {
        Schema::dropIfExists('ota_payouts');
        DB::statement('ALTER TABLE bookings DROP COLUMN ota_commission, DROP COLUMN payment_type');
    }
};
