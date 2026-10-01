<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Gapless document numbers (FR-4.3 bookings now; FR-7.8 invoices and receipts in M4). A number is
 * taken by locking the row inside the caller's transaction, so a rollback gives it back.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_sequences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hotel_id')->constrained()->restrictOnDelete();
            $table->string('series', 20);
            $table->string('period', 10)->default('');
            $table->unsignedBigInteger('next_value')->default(1);
            $table->timestampsTz();

            $table->unique(['hotel_id', 'series', 'period']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_sequences');
    }
};
