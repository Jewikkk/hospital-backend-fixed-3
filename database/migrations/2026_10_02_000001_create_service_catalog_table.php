<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The price list the hospital does not have.
 *
 * Every peso on every invoice in this system was typed by a human into the
 * create-invoice modal. There was no tariff anywhere: not a table, not a
 * column on `departments`, not a fee schedule. The only rates that existed in
 * the entire repository were a PHP array inside the seeder
 * (DatabaseSeeder::seedBilling), which the application itself could not read.
 *
 * That is why automatic charge capture could not be built: there was nothing
 * for it to read a price from.
 *
 * `department` is NOT NULL and defaults to '' rather than being nullable.
 * Empty means "applies to every department". A nullable column would have made
 * the uniqueness guarantee below meaningless, because MySQL and SQLite both
 * permit unlimited rows with NULL in a unique index - so every department-
 * specific override of one code would be allowed, and two rows claiming to be
 * the Internal Medicine room rate would silently tie.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_catalog', function (Blueprint $table) {
            $table->id();
            $table->string('code', 60)->unique();
            $table->string('name');
            // Room & Board | Professional Fee | Laboratory | Pharmacy | Supplies
            $table->string('category', 60);
            // day | test | item | procedure
            $table->string('unit', 20)->default('item');
            $table->decimal('price', 15, 2)->default(0);
            $table->string('department', 100)->default('');
            $table->boolean('active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();

            // The lookup ChargeBuilder actually performs: category, then
            // department-specific row first and the catch-all second.
            $table->index(['category', 'department', 'active'], 'svc_cat_lookup_idx');
            $table->index('name');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_catalog');
    }
};
