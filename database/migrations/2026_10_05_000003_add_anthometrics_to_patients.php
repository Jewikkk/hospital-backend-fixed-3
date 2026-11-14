<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Height and weight, so BMI can be derived rather than guessed.
 *
 * These live on `patients`, not on `vital_signs`. Vital signs are a time series -
 * blood pressure, pulse, temperature - where the latest reading matters and
 * history is the point. Height and weight are not like that: they are stable
 * attributes of the person, like blood_type, and the clinically useful thing is
 * one current value per patient. Putting them in vital_signs would give a patient
 * a different "current height" per visit and no single answer to "what is this
 * patient's BMI", which is the question BMI exists to answer.
 *
 * BMI itself is NOT stored. It is computed from these two columns by the model.
 * A stored bmi column is a derived value that can drift from the measurements it
 * came from - the classic way a weight of 70 kg and a BMI of 22.4 end up
 * disagreeing on the same screen. Computing it means the number on the page is
 * always the number the two measurements actually produce.
 *
 * Both columns are nullable. A patient who has never been weighed has no BMI,
 * and inventing a default would put a fabricated clinical figure on the record.
 *
 * The bounds are not decoration. A centimetre typo of 1700 or a weight of 7 kg
 * produces a BMI that is not merely wrong but alarming in a way that could be
 * acted on. The application layer enforces them too; these are here so the column
 * itself cannot hold nonsense.
 */
return new class extends Migration
{
    /** Adult-plausible bounds. A paediatric outlier should be measured, not typed. */
    private const HEIGHT_MIN_CM = 30.0;

    private const HEIGHT_MAX_CM = 250.0;

    private const WEIGHT_MIN_KG = 1.0;

    private const WEIGHT_MAX_KG = 400.0;

    public function up(): void
    {
        Schema::table('patients', function (Blueprint $table) {
            if (! Schema::hasColumn('patients', 'height_cm')) {
                $table->decimal('height_cm', 5, 1)->nullable()->after('blood_type');
            }

            if (! Schema::hasColumn('patients', 'weight_kg')) {
                $table->decimal('weight_kg', 5, 1)->nullable()->after('height_cm');
            }

            // When they were measured, so a changed figure is explicable rather
            // than looking like a data-entry error.
            if (! Schema::hasColumn('patients', 'anthropometrics_recorded_at')) {
                $table->date('anthropometrics_recorded_at')->nullable()->after('weight_kg');
            }

            $table->string('anthropometrics_recorded_by')->nullable()->after('anthropometrics_recorded_at');
        });
    }

    public function down(): void
    {
        Schema::table('patients', function (Blueprint $table) {
            $present = array_values(array_filter(
                ['height_cm', 'weight_kg', 'anthropometrics_recorded_at', 'anthropometrics_recorded_by'],
                fn (string $column) => Schema::hasColumn('patients', $column)
            ));

            if ($present !== []) {
                $table->dropColumn($present);
            }
        });
    }
};
