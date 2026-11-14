<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Draft bills, and the guarantee that there is only ever one of them.
 *
 * Until now an invoice was receivable the instant it was inserted. There was no
 * draft state, so the create-invoice form's one and only job was to make a
 * final, owing document by hand - and storeInvoice even let the operator pick
 * `Paid` as the status while paid_amount stayed 0, producing a row that said a
 * patient had settled a bill that no payment had ever touched.
 *
 * A generated bill cannot work that way. It is assembled from EMR records that
 * a human has not looked at yet, so it needs somewhere to sit while it waits
 * for review, and it must not enter the receivable, the KPIs or the discharge
 * gate until someone with billing authority says so.
 *
 * open_draft_key is the no-duplicates guarantee. It holds a key identifying
 * "the draft for this patient and this admission" while the invoice is a Draft
 * and NULL once finalized. MySQL and SQLite both permit unlimited rows with
 * NULL in a unique index, so a patient may have any number of finalized
 * invoices - including one per admission - while the database itself refuses a
 * second draft for the same stay. This is enforced by the index, not by
 * application code, so two officers clicking Generate Bill at the same moment
 * cannot race past a check-then-insert.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->timestamp('finalized_at')->nullable()->after('status');
            $table->foreignId('finalized_by')->nullable()->after('finalized_at')
                ->constrained('users')->nullOnDelete();
            // NULL except while status = 'Draft'. See the class docblock.
            $table->string('open_draft_key', 191)->nullable()->unique();
        });

        // Provenance. Without these, a generated line is just a description and
        // an amount, and there is no way to answer "why is this on this bill?"
        Schema::table('invoice_items', function (Blueprint $table) {
            $table->decimal('quantity', 10, 2)->nullable()->after('description');
            $table->decimal('unit_price', 15, 2)->nullable()->after('quantity');
            // lab_request | prescription | admission | manual
            $table->string('source_type', 40)->nullable()->after('unit_price');
            $table->unsignedBigInteger('source_id')->nullable()->after('source_type');
            $table->foreignId('catalog_item_id')->nullable()->after('source_id')
                ->constrained('service_catalog')->nullOnDelete();
        });

        // Charge attribution. laboratory_requests and prescriptions carry a
        // patient_id but no admission link, so a charge can only be attributed
        // to a stay by guessing from date ranges. Nullable throughout: most
        // records are outpatient and have no stay to point at.
        Schema::table('laboratory_requests', function (Blueprint $table) {
            $table->foreignId('admission_id')->nullable()->after('patient_id')
                ->constrained()->nullOnDelete();
        });

        Schema::table('prescriptions', function (Blueprint $table) {
            $table->foreignId('admission_id')->nullable()->after('patient_id')
                ->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('prescriptions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('admission_id');
        });

        Schema::table('laboratory_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('admission_id');
        });

        Schema::table('invoice_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('catalog_item_id');
            $table->dropColumn(['quantity', 'unit_price', 'source_type', 'source_id']);
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->dropConstrainedForeignId('finalized_by');
            $table->dropUnique(['open_draft_key']);
            $table->dropColumn(['finalized_at', 'open_draft_key']);
        });
    }
};
