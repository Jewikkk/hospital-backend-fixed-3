<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lets a data-subject request point at the record it concerns (one of the
 * patient's own visits, labs, prescriptions or invoices), so reviewers
 * never guess what a correction refers to. All nullable: general requests
 * carry no reference. Withdrawal is a status value, not a column.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('data_subject_requests', function (Blueprint $table) {
            $table->string('related_type', 32)->nullable()->after('details');
            $table->unsignedBigInteger('related_id')->nullable()->after('related_type');
            $table->string('related_label')->nullable()->after('related_id');
        });
    }

    public function down(): void
    {
        Schema::table('data_subject_requests', function (Blueprint $table) {
            $table->dropColumn(['related_type', 'related_id', 'related_label']);
        });
    }
};
