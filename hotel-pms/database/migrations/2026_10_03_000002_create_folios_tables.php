<?php

use App\Enums\TaxBasis;
use App\Enums\TaxCalculation;
use App\Services\Pricing\TaxCalculator;
use App\Services\Pricing\TaxRule;
use App\Support\Money\Money;
use Brick\Math\BigDecimal;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Folios (FR-7.1, FR-7.12): every booking has a main bill (position 1, billed to the guest) and
 * may get more, each billed to someone else (a company, a second guest). A booking room's nights
 * go to the bill it is routed to (main when folio_id is null).
 *
 * Room charges are the booking's nights. Each night now keeps the taxes it was priced with, so a
 * later change to the tax setup never alters a bill; existing nights are taxed with the current
 * setup here. Extras and discounts are folio lines: append-only (rule 6), corrected by a
 * reversing line that carries the reason.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('folios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hotel_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('booking_id');
            $table->smallInteger('position');
            $table->string('bill_to_name')->nullable();
            $table->boolean('bill_to_company')->default(false);
            $table->string('bill_to_tax_number', 64)->nullable();
            $table->string('bill_to_address', 500)->nullable();
            $table->string('bill_to_email')->nullable();
            $table->timestampsTz();

            $table->unique(['booking_id', 'position']);
            $table->unique(['hotel_id', 'id']);
            $table->unique(['booking_id', 'id']);
            $table->foreign(['hotel_id', 'booking_id'])->references(['hotel_id', 'id'])->on('bookings')->restrictOnDelete();
        });

        DB::statement('ALTER TABLE folios ADD CONSTRAINT folios_position CHECK (position >= 1)');
        DB::statement('CREATE TRIGGER folios_no_delete BEFORE DELETE ON folios FOR EACH ROW EXECUTE FUNCTION pms_prevent_delete()');
        DB::statement(<<<'SQL'
            INSERT INTO folios (hotel_id, booking_id, position, bill_to_company, created_at, updated_at)
            SELECT hotel_id, id, 1, false, now(), now() FROM bookings
            SQL);

        Schema::table('booking_rooms', function (Blueprint $table) {
            $table->unsignedBigInteger('folio_id')->nullable();
            $table->foreign(['booking_id', 'folio_id'])->references(['booking_id', 'id'])->on('folios')->restrictOnDelete();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE booking_room_nights
                ADD COLUMN tax_included numeric(15, 2) NOT NULL DEFAULT 0,
                ADD COLUMN tax_added numeric(15, 2) NOT NULL DEFAULT 0,
                ADD COLUMN taxes jsonb NOT NULL DEFAULT '[]'
            SQL);

        $this->taxExistingNights();

        Schema::create('folio_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hotel_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('booking_id');
            $table->unsignedBigInteger('folio_id');
            $table->string('type', 10);
            $table->unsignedBigInteger('extra_id')->nullable();
            $table->unsignedBigInteger('reverses_id')->nullable();
            $table->date('service_date');
            $table->string('description');
            $table->integer('quantity')->default(1);
            $table->decimal('unit_price', 15, 2);
            $table->decimal('amount', 15, 2);
            $table->decimal('tax_included', 15, 2)->default(0);
            $table->decimal('tax_added', 15, 2)->default(0);
            $table->jsonb('taxes')->default('[]');
            $table->decimal('discount_percent', 5, 2)->nullable();
            $table->char('currency', 3);
            $table->text('reason')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampsTz();

            $table->unique(['hotel_id', 'id']);
            $table->index(['hotel_id', 'booking_id']);
            $table->foreign(['hotel_id', 'booking_id'])->references(['hotel_id', 'id'])->on('bookings')->restrictOnDelete();
            $table->foreign(['booking_id', 'folio_id'])->references(['booking_id', 'id'])->on('folios')->restrictOnDelete();
            $table->foreign(['hotel_id', 'extra_id'])->references(['hotel_id', 'id'])->on('extras')->restrictOnDelete();
            $table->foreign(['hotel_id', 'reverses_id'])->references(['hotel_id', 'id'])->on('folio_lines')->restrictOnDelete();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE folio_lines
                ADD CONSTRAINT folio_lines_type CHECK (type IN ('extra', 'discount')),
                ADD CONSTRAINT folio_lines_quantity CHECK (quantity >= 1),
                ADD CONSTRAINT folio_lines_sign CHECK (
                    reverses_id IS NOT NULL
                    OR (type = 'extra' AND amount >= 0)
                    OR (type = 'discount' AND amount < 0)
                ),
                ADD CONSTRAINT folio_lines_reason CHECK ((reverses_id IS NULL AND type = 'extra') OR reason IS NOT NULL),
                ADD CONSTRAINT folio_lines_discount_percent CHECK (discount_percent IS NULL OR (discount_percent > 0 AND discount_percent <= 100)),
                ADD CONSTRAINT folio_lines_currency CHECK (currency ~ '^[A-Z]{3}$')
            SQL);

        DB::statement('CREATE UNIQUE INDEX folio_lines_one_reversal ON folio_lines (reverses_id) WHERE reverses_id IS NOT NULL');
        DB::statement('CREATE TRIGGER folio_lines_append_only BEFORE UPDATE OR DELETE ON folio_lines FOR EACH ROW EXECUTE FUNCTION pms_prevent_modification()');
    }

    public function down(): void
    {
        Schema::dropIfExists('folio_lines');
        DB::statement('ALTER TABLE booking_room_nights DROP COLUMN tax_included, DROP COLUMN tax_added, DROP COLUMN taxes');

        Schema::table('booking_rooms', function (Blueprint $table) {
            $table->dropForeign(['booking_id', 'folio_id']);
            $table->dropColumn('folio_id');
        });

        Schema::dropIfExists('folios');
    }

    /**
     * Existing nights get the hotel's current room taxes, computed like new ones: per night, with
     * per-stay taxes on the room's first night.
     */
    private function taxExistingNights(): void
    {
        $calculator = new TaxCalculator;

        foreach (DB::table('hotels')->get(['id', 'currency']) as $hotel) {
            $rules = DB::table('taxes')
                ->where('hotel_id', $hotel->id)->where('is_active', true)->where('applies_to_rooms', true)
                ->orderBy('sort_order')->orderBy('id')
                ->get()
                ->map(fn (object $tax): TaxRule => new TaxRule(
                    (int) $tax->id,
                    (string) $tax->name,
                    TaxCalculation::from($tax->calculation),
                    $tax->rate !== null ? BigDecimal::of($tax->rate) : null,
                    $tax->amount !== null ? Money::of($tax->amount, $hotel->currency) : null,
                    $tax->basis !== null ? TaxBasis::from($tax->basis) : null,
                    (bool) $tax->is_inclusive,
                ))
                ->all();

            if ($rules === []) {
                continue;
            }

            DB::table('booking_room_nights AS n')
                ->join('booking_rooms AS r', 'r.id', '=', 'n.booking_room_id')
                ->where('n.hotel_id', $hotel->id)
                ->orderBy('n.id')
                ->select(['n.id', 'n.date', 'n.price', 'n.currency', 'r.arrival', 'r.adults', 'r.children'])
                ->chunk(500, function ($nights) use ($calculator, $rules): void {
                    foreach ($nights as $night) {
                        $breakdown = $calculator->forLine(
                            Money::of((string) $night->price, $night->currency),
                            $rules,
                            (int) $night->adults + (int) $night->children,
                            (string) $night->date === (string) $night->arrival,
                        );

                        DB::table('booking_room_nights')->where('id', $night->id)->update([
                            'tax_included' => $breakdown->includedTotal()->toDecimal(),
                            'tax_added' => $breakdown->addedTotal()->toDecimal(),
                            'taxes' => json_encode($breakdown->toArray()['lines']),
                        ]);
                    }
                });
        }
    }
};
