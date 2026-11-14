<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Core clinical demographics for the patient registry.
 *
 * Registration captured a bare phone number as the emergency contact with
 * nothing to identify the person or their relationship to the patient, and no
 * PhilHealth or PhilSys number — both of which the billing and claims modules
 * need and which can only be collected once, at registration.
 *
 * `address` is split into street / city / province. One free-text blob from a
 * single-line input cannot be validated, cannot be aggregated, and cannot
 * answer "admissions by city". Splitting it makes address-by-city reporting
 * possible, which is the reason to do it rather than cosmetics.
 *
 * The old `address` column is NOT dropped. It still holds the encrypted
 * original, so no data is lost and this migration is reversible. The new
 * columns are encrypted at rest like it (Patient casts them as `encrypted`),
 * so three encrypted columns instead of one is the correct trade for a
 * hospital registry — searchability is the acknowledged limitation of
 * encrypting PII at all, not something splitting makes worse.
 *
 * The backfill parses the existing single-line values on their last commas,
 * which is how the seeded addresses were written. Anything that does not parse
 * is kept whole in address_street rather than discarded, so nothing is lost.
 */
return new class extends Migration
{
    /** Columns added, in the order the model declares them. */
    private const COLUMNS = [
        'address_street',
        'address_city',
        'address_province',
        'emergency_contact_name',
        'emergency_contact_relationship',
        'philhealth_no',
        'philsys_no',
    ];

    public function up(): void
    {
        // The encrypted PII columns are TEXT, not VARCHAR(255).
        //
        // `encrypted` casts store base64 ciphertext, which is roughly 2.4x the
        // plaintext plus a ~180-byte envelope. A varchar(255) therefore holds
        // only ~44 plaintext characters, and anything longer fails with "Data
        // too long" under strict mode. `patients.address` was already declared
        // varchar(255); it never overflowed only because the form input was a
        // single short line. Splitting the address makes the real length
        // obvious, so the type is corrected here for all of them.
        //
        // These are separate Schema calls on purpose. A single ALTER carrying
        // both DROP and CHANGE is not atomic on MySQL: when the CHANGE half is
        // rejected the DROPs stay applied, which leaves the table half-migrated
        // and makes the rollback unrunnable. One statement per concern.
        Schema::table('patients', function (Blueprint $table) {
            $table->text('address_street')->nullable()->after('address');
            $table->text('address_city')->nullable()->after('address_street');
            $table->text('address_province')->nullable()->after('address_city');

            $table->text('emergency_contact_name')->nullable()->after('emergency_contact');
            $table->text('emergency_contact_relationship')->nullable()->after('emergency_contact_name');

            // Both national health IDs are encrypted, so both need TEXT. A
            // varchar(50) holds roughly a dozen characters of ciphertext.
            $table->text('philhealth_no')->nullable()->after('emergency_contact_relationship');
            $table->text('philsys_no')->nullable()->after('philhealth_no');
        });

        Schema::table('patients', function (Blueprint $table) {
            $table->text('address')->nullable()->change();
            $table->text('emergency_contact')->nullable()->change();
        });

        // gender, blood_type and status are MySQL ENUM columns. The form was
        // given a free-text "Other (please specify)" escape, but an ENUM
        // silently truncates any value outside its list — writing "Non-binary"
        // raised "Data truncated for column 'gender'" and stored nothing. The
        // escape was decorative until these became strings.
        Schema::table('patients', function (Blueprint $table) {
            $table->string('gender')->nullable()->change();
            $table->string('blood_type')->nullable()->change();
            $table->string('status')->nullable()->change();
        });

        $this->backfillAddress();
    }

    /**
     * Rollback removes the added columns.
     *
     * The column *types* are deliberately NOT reverted, and this is the important
     * part:
     *
     *  - Narrowing address / emergency_contact back to varchar(255) truncates
     *    ciphertext that no longer fits, and MySQL rejects the ALTER outright once
     *    real data is present. That failure leaves the table half-migrated.
     *  - Narrowing gender / blood_type / status back to ENUM would truncate any
     *    free-text value the form now accepts.
     *
     * Restoring either would mean destroying stored patient PII or failing
     * mid-rollback, so the widening is treated as one-way. Widening a column to
     * hold ciphertext is not something an application normally reverses anyway.
     */
    public function down(): void
    {
        Schema::table('patients', function (Blueprint $table) {
            $table->dropColumn(self::COLUMNS);
        });
    }

    /**
     * Split the existing encrypted address into the three columns, keeping the
     * original column untouched.
     */
    private function backfillAddress(): void
    {
        foreach (DB::table('patients')->select(['id', 'address'])->cursor() as $row) {
            $address = $this->decrypt($row->address);

            if ($address === null || trim($address) === '') {
                continue;
            }

            [$street, $city, $province] = $this->splitAddress($address);

            DB::table('patients')->where('id', $row->id)->update([
                'address_street' => $street !== null ? Crypt::encryptString($street) : null,
                'address_city' => $city !== null ? Crypt::encryptString($city) : null,
                'address_province' => $province !== null ? Crypt::encryptString($province) : null,
            ]);
        }
    }

    /**
     * "123 Main St, Quezon City, Metro Manila" -> street, city, province.
     *
     * Three or more segments read as street, city, then everything remaining as
     * the region ("Metro Manila" is a region, not a province, and some regions
     * are written with commas of their own).
     *
     * Two segments mean no street line was recorded — the seeded addresses are
     * all "Quezon City, Metro Manila" — so they are city and region. Reading
     * the first as the street is what an earlier draft did, and it filed every
     * seeded patient's city under street with the region under city.
     *
     * A single segment is a street line with no city or region, and stays in
     * the street. Nothing is ever dropped: an unparseable value is kept whole
     * in the street rather than discarded.
     *
     * @return array{0: ?string, 1: ?string, 2: ?string}
     */
    private function splitAddress(string $address): array
    {
        $parts = array_values(array_filter(
            array_map('trim', explode(',', $address)),
            fn ($part) => $part !== ''
        ));

        if (count($parts) >= 3) {
            return [
                $parts[0],
                $parts[1],
                implode(', ', array_slice($parts, 2)),
            ];
        }

        if (count($parts) === 2) {
            return [null, $parts[0], $parts[1]];
        }

        return [$address, null, null];
    }

    private function decrypt(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            return Crypt::decryptString($value);
        } catch (Throwable) {
            // A plaintext row (pre-encryption, or a bad APP_KEY). Read it as-is
            // rather than failing the migration.
            return $value;
        }
    }
};
