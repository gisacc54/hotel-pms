<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Bookings (FR-4.1–4.14): one booking, one or more rooms (FR-4.13), one row per night sold with
 * its price (FR-4.6; what availability counts), and the guests staying (FR-6.5).
 *
 * Bookings and booking rooms are never deleted (rule 6): cancellations and no-shows change the
 * status. OTA columns are filled by the Channex module from Milestone 5. Nights are replaced
 * when a booking changes; they are derived data, not history (the activity log keeps that).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION pms_prevent_delete() RETURNS trigger AS $$
            BEGIN
                IF current_setting('app.allow_immutable_write', true) = 'on' THEN
                    RETURN OLD;
                END IF;

                RAISE EXCEPTION 'Rows of % are never deleted; change their status instead.', TG_TABLE_NAME
                    USING ERRCODE = 'restrict_violation';
            END;
            $$ LANGUAGE plpgsql
            SQL);

        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hotel_id')->constrained()->restrictOnDelete();
            $table->string('number', 30);
            $table->string('source', 20);
            $table->string('status', 20)->default('confirmed');
            $table->unsignedBigInteger('guest_id');
            $table->date('arrival');
            $table->date('departure');
            $table->smallInteger('adults')->default(1);
            $table->smallInteger('children')->default(0);
            $table->smallInteger('infants')->default(0);
            $table->char('currency', 3);
            $table->decimal('total_amount', 15, 2)->default(0);
            $table->string('payment_collect', 10)->default('hotel');
            $table->string('payment_status', 20)->default('unpaid');
            $table->string('ota_name', 50)->nullable();
            $table->string('ota_reservation_code', 100)->nullable();
            $table->uuid('channex_booking_id')->nullable();
            $table->uuid('channex_revision_id')->nullable();
            $table->string('arrival_time', 5)->nullable();
            $table->text('notes')->nullable();
            $table->timestampTz('confirmation_sent_at')->nullable();
            $table->timestampTz('checked_in_at')->nullable();
            $table->foreignId('checked_in_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('checked_out_at')->nullable();
            $table->foreignId('checked_out_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('cancellation_reason')->nullable();
            $table->decimal('cancellation_fee', 15, 2)->nullable();
            $table->timestampTz('no_show_at')->nullable();
            $table->foreignId('no_show_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampsTz();

            $table->unique(['hotel_id', 'number']);
            $table->unique(['hotel_id', 'id']);
            $table->unique(['hotel_id', 'channex_booking_id']);
            $table->index(['hotel_id', 'arrival']);
            $table->index(['hotel_id', 'departure']);
            $table->index(['hotel_id', 'status']);
            $table->index(['hotel_id', 'guest_id']);
            $table->foreign(['hotel_id', 'guest_id'])->references(['hotel_id', 'id'])->on('guests')->restrictOnDelete();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE bookings
                ADD COLUMN stay daterange GENERATED ALWAYS AS (daterange(arrival, departure, '[)')) STORED,
                ADD CONSTRAINT bookings_dates CHECK (departure > arrival),
                ADD CONSTRAINT bookings_source CHECK (source IN ('walk_in', 'phone', 'email', 'whatsapp', 'ota')),
                ADD CONSTRAINT bookings_status CHECK (status IN ('confirmed', 'checked_in', 'checked_out', 'cancelled', 'no_show')),
                ADD CONSTRAINT bookings_guests CHECK (adults >= 1 AND children >= 0 AND infants >= 0),
                ADD CONSTRAINT bookings_payment_collect CHECK (payment_collect IN ('hotel', 'ota')),
                ADD CONSTRAINT bookings_payment_status CHECK (payment_status IN ('unpaid', 'deposit_paid', 'partly_paid', 'paid', 'prepaid_via_ota', 'refunded')),
                ADD CONSTRAINT bookings_amounts CHECK (total_amount >= 0 AND (cancellation_fee IS NULL OR cancellation_fee >= 0)),
                ADD CONSTRAINT bookings_arrival_time CHECK (arrival_time IS NULL OR arrival_time ~ '^([01][0-9]|2[0-3]):[0-5][0-9]$')
            SQL);

        DB::statement('CREATE INDEX bookings_stay ON bookings USING gist (hotel_id, stay)');
        DB::statement('CREATE TRIGGER bookings_no_delete BEFORE DELETE ON bookings FOR EACH ROW EXECUTE FUNCTION pms_prevent_delete()');

        Schema::create('booking_rooms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hotel_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('booking_id');
            $table->smallInteger('position')->default(1);
            $table->unsignedBigInteger('room_type_id')->nullable();
            $table->unsignedBigInteger('rate_plan_id')->nullable();
            $table->date('arrival');
            $table->date('departure');
            $table->smallInteger('adults')->default(1);
            $table->smallInteger('children')->default(0);
            $table->smallInteger('infants')->default(0);
            $table->jsonb('guest_names')->nullable();
            $table->decimal('amount', 15, 2)->default(0);
            $table->char('currency', 3);
            $table->string('status', 10)->default('active');
            $table->uuid('channex_room_type_id')->nullable();
            $table->uuid('channex_rate_plan_id')->nullable();
            $table->jsonb('meta')->nullable();
            $table->timestampsTz();

            $table->unique(['hotel_id', 'id']);
            $table->index(['hotel_id', 'booking_id']);
            $table->foreign(['hotel_id', 'booking_id'])->references(['hotel_id', 'id'])->on('bookings')->restrictOnDelete();
            $table->foreign(['hotel_id', 'room_type_id'])->references(['hotel_id', 'id'])->on('room_types')->restrictOnDelete();
            $table->foreign(['hotel_id', 'rate_plan_id'])->references(['hotel_id', 'id'])->on('rate_plans')->restrictOnDelete();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE booking_rooms
                ADD COLUMN stay daterange GENERATED ALWAYS AS (daterange(arrival, departure, '[)')) STORED,
                ADD CONSTRAINT booking_rooms_dates CHECK (departure > arrival),
                ADD CONSTRAINT booking_rooms_status CHECK (status IN ('active', 'cancelled')),
                ADD CONSTRAINT booking_rooms_guests CHECK (adults >= 1 AND children >= 0 AND infants >= 0),
                ADD CONSTRAINT booking_rooms_amount CHECK (amount >= 0)
            SQL);

        DB::statement('CREATE TRIGGER booking_rooms_no_delete BEFORE DELETE ON booking_rooms FOR EACH ROW EXECUTE FUNCTION pms_prevent_delete()');

        Schema::create('booking_room_nights', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hotel_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('booking_id');
            $table->unsignedBigInteger('booking_room_id');
            $table->date('date');
            $table->unsignedBigInteger('room_type_id')->nullable();
            $table->unsignedBigInteger('rate_plan_id')->nullable();
            $table->smallInteger('adults')->default(1);
            $table->decimal('price', 15, 2);
            $table->char('currency', 3);
            $table->timestampsTz();

            $table->unique(['booking_room_id', 'date']);
            $table->index(['hotel_id', 'date']);
            $table->index(['hotel_id', 'booking_id']);
            $table->foreign(['hotel_id', 'booking_id'])->references(['hotel_id', 'id'])->on('bookings')->restrictOnDelete();
            $table->foreign(['hotel_id', 'booking_room_id'])->references(['hotel_id', 'id'])->on('booking_rooms')->restrictOnDelete();
            $table->foreign(['hotel_id', 'room_type_id'])->references(['hotel_id', 'id'])->on('room_types')->restrictOnDelete();
            $table->foreign(['hotel_id', 'rate_plan_id'])->references(['hotel_id', 'id'])->on('rate_plans')->restrictOnDelete();
        });

        DB::statement('ALTER TABLE booking_room_nights ADD CONSTRAINT booking_room_nights_price CHECK (price >= 0 AND adults >= 1)');

        Schema::create('booking_guests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hotel_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('booking_id');
            $table->unsignedBigInteger('booking_room_id')->nullable();
            $table->unsignedBigInteger('guest_id');
            $table->boolean('is_primary')->default(false);
            $table->timestampsTz();

            $table->unique(['booking_id', 'guest_id']);
            $table->index(['hotel_id', 'guest_id']);
            $table->foreign(['hotel_id', 'booking_id'])->references(['hotel_id', 'id'])->on('bookings')->restrictOnDelete();
            $table->foreign(['hotel_id', 'booking_room_id'])->references(['hotel_id', 'id'])->on('booking_rooms')->restrictOnDelete();
            $table->foreign(['hotel_id', 'guest_id'])->references(['hotel_id', 'id'])->on('guests')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_guests');
        Schema::dropIfExists('booking_room_nights');
        Schema::dropIfExists('booking_rooms');
        Schema::dropIfExists('bookings');
        DB::statement('DROP FUNCTION IF EXISTS pms_prevent_delete()');
    }
};
