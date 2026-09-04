<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Issue #50 Secure Design — atomic document sequences.
 *
 * Replaces the count()+exists loops for invoice/receipt numbers with a
 * locked counter row per prefix, so concurrent creators serialize on the
 * row lock instead of racing on SELECT COUNT. One row per number prefix
 * (e.g. INV-2026-0905-, RCPT-2026-); counters never reset so numbers stay
 * unique even after voids (voided invoices are soft-deleted, never reused).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('billing_sequences', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->unsignedBigInteger('last_number')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_sequences');
    }
};
