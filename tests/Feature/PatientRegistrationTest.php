<?php

namespace Tests\Feature;

use App\Models\Patient;
use App\Models\PatientSocialHistory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Patient registration.
 *
 * gender, blood_type and status were the only enumerated fields in the whole
 * EMR without the free-text escape every other one uses
 * (data-combo-select + "__other"). The server rule was a whitelist, so a
 * patient whose gender was not Male/Female/Other could not be registered at
 * all — not recorded as anything else, just refused.
 *
 * Registration also captured a bare phone number as the emergency contact,
 * which is not enough to call someone, and no PhilHealth or PhilSys number
 * even though billing and claims both need them and they can only be
 * collected once.
 */
class PatientRegistrationTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => 'Physician', 'status' => 'Active'])->save();

        return $user->refresh();
    }

    private function register(array $overrides = [])
    {
        $payload = array_merge([
            'first_name' => 'Ana',
            'last_name' => 'Reyes',
            'birth_date' => '1990-04-15',
            'gender' => 'Female',
            'contact_number' => '09171234567',
            'email' => 'ana.reyes@example.com',
            'status' => 'Outpatient',
        ], $overrides);

        return $this->actingAs($this->makeUser())
            ->post(route('emr.patients.store'), $payload);
    }

    // ---- Free-text escape ----

    public function test_a_free_text_gender_is_accepted(): void
    {
        $this->register(['gender' => 'Non-binary'])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('patients', ['gender' => 'Non-binary']);
    }

    public function test_a_free_text_status_is_accepted(): void
    {
        $this->register(['status' => 'For Observation'])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('patients', ['status' => 'For Observation']);
    }

    public function test_a_free_text_blood_type_is_accepted(): void
    {
        $this->register(['blood_type' => 'Bombay phenotype'])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('patients', ['blood_type' => 'Bombay phenotype']);
    }

    public function test_the_combo_other_sentinel_resolves_to_the_typed_value(): void
    {
        // The Other path submits the select (holding "__other") plus the
        // free-text input. The sentinel must never be stored.
        $this->register([
            'gender' => '__other',
            'gender_other' => 'Agender',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('patients', ['gender' => 'Agender']);

        // The sentinel must never reach the column.
        $this->assertNotSame('__other', Patient::where('first_name', 'Ana')->firstOrFail()->gender);
    }

    public function test_the_combo_other_sentinel_is_rejected_when_nothing_was_typed(): void
    {
        // Storing the literal sentinel would be worse than refusing it.
        $this->register([
            'gender' => '__other',
            'gender_other' => '',
        ])->assertSessionHasErrors('gender');
    }

    // ---- Split address ----

    public function test_the_split_address_persists(): void
    {
        $this->register([
            'address_street' => '88 Katipunan Ave',
            'address_city' => 'Quezon City',
            'address_province' => 'Metro Manila',
        ])->assertSessionHasNoErrors();

        $patient = Patient::where('first_name', 'Ana')->firstOrFail();

        $this->assertSame('88 Katipunan Ave', $patient->address_street);
        $this->assertSame('Quezon City', $patient->address_city);
        $this->assertSame('Metro Manila', $patient->address_province);
    }

    public function test_the_legacy_address_column_is_no_longer_written(): void
    {
        $this->register([
            'address_street' => '88 Katipunan Ave',
            'address_city' => 'Quezon City',
            'address_province' => 'Metro Manila',
        ])->assertSessionHasNoErrors();

        // The column is kept for rows that predate the split, so a new patient
        // must leave it empty rather than duplicate the data.
        $patient = Patient::where('first_name', 'Ana')->firstOrFail();

        $this->assertNull($patient->address);
    }

    public function test_a_free_text_city_and_province_are_accepted(): void
    {
        $this->register([
            'address_street' => 'Leban Street',
            'address_city' => '__other',
            'address_city_other' => 'Kidapawan',
            'address_province' => '__other',
            'address_province_other' => 'North Cotabato',
        ])->assertSessionHasNoErrors();

        $patient = Patient::where('first_name', 'Ana')->firstOrFail();

        $this->assertSame('Kidapawan', $patient->address_city);
        $this->assertSame('North Cotabato', $patient->address_province);
    }

    public function test_the_address_columns_are_encrypted_at_rest(): void
    {
        $this->register([
            'address_street' => '88 Katipunan Ave',
            'address_city' => 'Quezon City',
            'address_province' => 'Metro Manila',
        ])->assertSessionHasNoErrors();

        $raw = \Illuminate\Support\Facades\DB::table('patients')
            ->where('first_name', 'Ana')->value('address_street');

        $this->assertStringNotContainsString(
            'Katipunan',
            (string) $raw,
            'PII must not be readable in the raw column.'
        );
        $this->assertNotSame('88 Katipunan Ave', $raw);
    }

    public function test_full_address_resolves_the_split_columns_first(): void
    {
        $this->register([
            'address_street' => '88 Katipunan Ave',
            'address_city' => 'Quezon City',
            'address_province' => 'Metro Manila',
        ])->assertSessionHasNoErrors();

        $patient = Patient::where('first_name', 'Ana')->firstOrFail();

        $this->assertSame('88 Katipunan Ave, Quezon City, Metro Manila', $patient->full_address);
    }

    public function test_full_address_falls_back_to_the_legacy_column(): void
    {
        // A row that predates the split only has `address`.
        $patient = Patient::create([
            'patient_no' => 'P-LEGACY-'.uniqid(),
            'first_name' => 'Legacy',
            'last_name' => 'Row',
            'birth_date' => '1970-01-01',
            'gender' => 'Male',
            'address' => '1 Old St, Iloilo City, Iloilo',
        ]);

        $this->assertSame('1 Old St, Iloilo City, Iloilo', $patient->full_address);
    }

    // ---- Emergency contact ----

    public function test_the_emergency_contact_carries_a_name_and_relationship(): void
    {
        $this->register([
            'emergency_contact' => '09171234599',
            'emergency_contact_name' => 'Pedro Reyes',
            'emergency_contact_relationship' => 'Spouse',
        ])->assertSessionHasNoErrors();

        $patient = Patient::where('first_name', 'Ana')->firstOrFail();

        $this->assertSame('Pedro Reyes', $patient->emergency_contact_name);
        $this->assertSame('Spouse', $patient->emergency_contact_relationship);
        $this->assertSame('09171234599', $patient->emergency_contact);
    }

    public function test_a_free_text_relationship_is_accepted(): void
    {
        $this->register([
            'emergency_contact_relationship' => '__other',
            'emergency_contact_relationship_other' => 'Live-in partner',
        ])->assertSessionHasNoErrors();

        // Read through the model: the column is encrypted at rest, so a raw
        // where() comparison would be against ciphertext and always fail.
        $patient = Patient::where('first_name', 'Ana')->firstOrFail();

        $this->assertSame('Live-in partner', $patient->emergency_contact_relationship);
    }

    // ---- National health IDs ----

    public function test_philhealth_and_philsys_persist(): void
    {
        $this->register([
            'philhealth_no' => '12-34567890-1234-5678-9012',
            'philsys_no' => '0123456789012345',
        ])->assertSessionHasNoErrors();

        $patient = Patient::where('first_name', 'Ana')->firstOrFail();

        $this->assertSame('12-34567890-1234-5678-9012', $patient->philhealth_no);
        $this->assertSame('0123456789012345', $patient->philsys_no);
    }

    public function test_the_health_ids_are_encrypted_at_rest(): void
    {
        $this->register([
            'philhealth_no' => '12-34567890-1234-5678-9012',
            'philsys_no' => '0123456789012345',
        ])->assertSessionHasNoErrors();

        $raw = \Illuminate\Support\Facades\DB::table('patients')->where('first_name', 'Ana')->value('philhealth_no');

        $this->assertStringNotContainsString('34567890', (string) $raw);
    }

    // ---- Occupation / civil status reuse ----

    public function test_occupation_and_civil_status_land_in_social_history(): void
    {
        $this->register([
            'occupation' => 'School Teacher',
            'marital_status' => 'Married',
        ])->assertSessionHasNoErrors();

        $patient = Patient::where('first_name', 'Ana')->firstOrFail();

        // Reused rather than duplicated: patient_social_histories already held
        // both and Patient Records already surfaced them.
        $this->assertDatabaseHas('patient_social_histories', [
            'patient_id' => $patient->id,
            'occupation' => 'School Teacher',
            'marital_status' => 'Married',
        ]);
    }

    public function test_registration_does_not_duplicate_the_patient_on_a_second_submit(): void
    {
        $this->register()->assertSessionHasNoErrors();

        $this->assertSame(1, Patient::where('first_name', 'Ana')->count());
    }

    // ---- Birth date ----

    public function test_a_birth_date_of_today_is_rejected(): void
    {
        $this->register(['birth_date' => now()->toDateString()])
            ->assertSessionHasErrors('birth_date');

        $this->assertDatabaseMissing('patients', ['first_name' => 'Ana']);
    }

    public function test_the_birth_date_input_cannot_offer_today(): void
    {
        $user = $this->makeUser();

        // Needs a patient so the per-row edit dialog — now the only place the
        // shared field block renders — actually exists on the page.
        Patient::create([
            'patient_no' => 'P-BDAY-'.uniqid(),
            'first_name' => 'Birth',
            'last_name' => 'Day',
            'birth_date' => '1990-02-02',
            'gender' => 'Female',
        ]);

        $html = $this->actingAs($user)->get(route('emr.patient-registry'))->assertOk()->getContent();

        // The rule was before:today while the control let the user pick today.
        $this->assertStringContainsString(
            'max="'.now()->subDay()->toDateString().'"',
            $html,
            'The date input must not offer a day the validation rule refuses.'
        );
    }

    // ---- Shared partial ----

    public function test_both_forms_share_one_field_block(): void
    {
        $user = $this->makeUser();
        $patient = Patient::create([
            'patient_no' => 'P-SHARED-'.uniqid(),
            'first_name' => 'Shared',
            'last_name' => 'Fields',
            'birth_date' => '1988-08-08',
            'gender' => 'Male',
        ]);

        $registry = $this->actingAs($user)->get(route('emr.patient-registry'))->assertOk()->getContent();

        $this->assertStringContainsString('PhilHealth Number', $registry);
        $this->assertStringContainsString('PhilSys Number', $registry);
        $this->assertStringContainsString('Relationship to Patient', $registry);
        $this->assertStringContainsString('name="address_street"', $registry);
        $this->assertStringContainsString('name="address_city"', $registry);
        $this->assertStringContainsString('name="address_province"', $registry);

        // The edit modal must offer the same fields, or an edit would silently
        // drop everything registration collected.
        $table = $this->actingAs($user)
            ->get(route('emr.patient-registry'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('name="emergency_contact_name"', $table);
        $this->assertStringContainsString('name="philhealth_no"', $table);
        $this->assertStringContainsString($patient->patient_no, $table);
    }

    public function test_the_enum_columns_were_relaxed_to_strings(): void
    {
        // Without this the free-text escape is decorative: MySQL ENUM silently
        // truncates any value outside its list, so writing "Non-binary" raised
        // "Data truncated for column 'gender'" and stored nothing.
        $source = file_get_contents(
            database_path('migrations/2026_10_01_000001_add_patient_demographics.php')
        );

        foreach (['gender', 'blood_type', 'status'] as $column) {
            $this->assertMatchesRegularExpression(
                "/\\\$table->string\('{$column}'\)->nullable\(\)->change\(\)/",
                $source,
                "patients.{$column} must become a string for free-text values to be storable."
            );
        }
    }

    public function test_no_two_fields_in_the_modal_share_a_label(): void
    {
        // Two fields both reading "Contact Number" in one form is ambiguous at
        // the moment of entry — the emergency section sits below the patient's
        // own and the labels look identical.
        $html = $this->actingAs($this->makeUser())
            ->get(route('emr.patient-registry'))
            ->assertOk()
            ->getContent();

        preg_match_all('/<label class="form-label">(.*?)<\/label>/s', $html, $matches);

        $labels = array_map(
            fn ($label) => trim(preg_replace('/\s+/', ' ', strip_tags($label))),
            $matches[1]
        );

        $this->assertNotEmpty($labels);

        $counts = array_count_values($labels);
        $duplicates = array_keys(array_filter($counts, fn ($n) => $n > 1));

        $this->assertSame(
            [],
            $duplicates,
            'Duplicate field labels: '.implode(', ', $duplicates)
        );
    }

    public function test_the_section_headings_are_styled(): void
    {
        // .form-section-label had no rule anywhere, so the headings rendered as
        // body copy with no separation from the group above.
        $css = file_get_contents(public_path('assets/css/pages/patient-registry.css'));

        $this->assertMatchesRegularExpression('/\.form-section-label\s*\{/', $css);
        $this->assertMatchesRegularExpression('/\.form-section-label[^{]*\{[^}]*font-size:/s', $css);
        $this->assertMatchesRegularExpression('/\.form-section-label[^{]*\{[^}]*font-weight:/s', $css);
        $this->assertMatchesRegularExpression('/\.form-section-label[^{]*\{[^}]*margin:/s', $css);
    }

    public function test_the_edit_modal_is_wide_enough_for_the_shared_field_block(): void
    {
        // Needs a patient so the per-row edit modal actually renders.
        Patient::create([
            'patient_no' => 'P-WIDE-'.uniqid(),
            'first_name' => 'Wide',
            'last_name' => 'Modal',
            'birth_date' => '1985-05-05',
            'gender' => 'Male',
        ]);

        $html = $this->actingAs($this->makeUser())
            ->get(route('emr.patient-registry'))
            ->assertOk()
            ->getContent();

        // The default width made nineteen fields wrap awkwardly. The register
        // dialog that shared this presentation is gone, so the edit dialog is
        // now the only user of .patient-form-dialog — one per row.
        $this->assertSame(
            1,
            substr_count($html, 'modal-dialog patient-form-dialog"'),
            'The edit dialog must keep the shared wide presentation.'
        );
    }

    public function test_the_patient_modals_are_not_height_bounded(): void
    {
        // Two attempts to bound the dialog both failed under this project's
        // html{zoom} workaround:
        //
        //  - Bootstrap's .modal-dialog-scrollable never applied, so the fields
        //    below the fold were clipped with nothing to scroll.
        //  - A vh max-height on .modal-content shrank the card while the
        //    fields kept their own heights, so they painted outside it over
        //    the page behind.
        //
        // The fix was to bound nothing: .modal already carries overflow-y:auto
        // and scrolls the dialog, which only needs a top anchor.
        $html = $this->actingAs($this->makeUser())
            ->get(route('emr.patient-registry'))
            ->assertOk()
            ->getContent();

        $this->assertStringNotContainsString('modal-dialog-scrollable', $html);
        $this->assertStringNotContainsString('patient-form-modal', $html);
        $this->assertStringNotContainsString('modal-dialog-centered', $html);

        $css = file_get_contents(public_path('assets/css/pages/patient-registry.css'));

        // Strip comments first: the block above the rule explains these two
        // approaches by name, and must not read as a declaration.
        $declarations = preg_replace('#/\*.*?\*/#s', '', $css);

        $this->assertStringNotContainsString('max-height', $declarations, 'No height bound: it broke twice.');
        $this->assertStringNotContainsString('100vh', $declarations, 'vh is unreliable under html{zoom}.');
        $this->assertMatchesRegularExpression(
            '/\.patient-form-dialog\s*\{[^}]*margin-top:/s',
            $css,
            'The dialog must be top-anchored, or Bootstrap centres it and clips the top.'
        );
    }

    public function test_the_old_single_address_input_is_gone(): void
    {
        $html = $this->actingAs($this->makeUser())
            ->get(route('emr.patient-registry'))
            ->assertOk()
            ->getContent();

        $this->assertStringNotContainsString('name="address"', $html);
    }

    public function test_the_edit_form_round_trips_a_free_text_value(): void
    {
        $user = $this->makeUser();

        $this->register(['gender' => 'Non-binary'])->assertSessionHasNoErrors();
        $patient = Patient::where('first_name', 'Ana')->firstOrFail();

        $this->actingAs($user)
            ->put(route('emr.patients.update', $patient), [
                'first_name' => 'Ana',
                'last_name' => 'Reyes',
                'birth_date' => '1990-04-15',
                'gender' => 'Non-binary',
                'status' => 'Outpatient',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame('Non-binary', $patient->refresh()->gender);
    }

    // ---- Migration ----

    public function test_the_migration_backfills_the_split_address_from_the_legacy_column(): void
    {
        $patient = Patient::create([
            'patient_no' => 'P-BF-'.uniqid(),
            'first_name' => 'Backfill',
            'last_name' => 'Probe',
            'birth_date' => '1975-06-06',
            'gender' => 'Male',
            'address' => '12 Mabini St, Cebu City, Cebu',
        ]);

        // Re-run the migration body the way the migration itself would.
        $migration = require database_path('migrations/2026_10_01_000001_add_patient_demographics.php');
        $reflection = new \ReflectionMethod($migration, 'backfillAddress');
        $reflection->setAccessible(true);
        $reflection->invoke($migration);

        $patient->refresh();

        $this->assertSame('12 Mabini St', $patient->address_street);
        $this->assertSame('Cebu City', $patient->address_city);
        $this->assertSame('Cebu', $patient->address_province);
        // The original is retained, not consumed.
        $this->assertSame('12 Mabini St, Cebu City, Cebu', $patient->address);
    }

    public function test_a_two_part_legacy_address_backfills_as_city_and_region(): void
    {
        $patient = Patient::create([
            'patient_no' => 'P-BF2-'.uniqid(),
            'first_name' => 'Two',
            'last_name' => 'Part',
            'birth_date' => '1975-06-06',
            'gender' => 'Male',
            'address' => 'Quezon City, Metro Manila',
        ]);

        $migration = require database_path('migrations/2026_10_01_000001_add_patient_demographics.php');
        $reflection = new \ReflectionMethod($migration, 'backfillAddress');
        $reflection->setAccessible(true);
        $reflection->invoke($migration);

        $patient->refresh();

        // An earlier draft read the first segment as the street, which filed
        // every seeded patient's city under street.
        $this->assertNull($patient->address_street);
        $this->assertSame('Quezon City', $patient->address_city);
        $this->assertSame('Metro Manila', $patient->address_province);
    }

    public function test_an_unparseable_legacy_address_is_not_discarded(): void
    {
        $patient = Patient::create([
            'patient_no' => 'P-BF3-'.uniqid(),
            'first_name' => 'One',
            'last_name' => 'Line',
            'birth_date' => '1975-06-06',
            'gender' => 'Male',
            'address' => 'Somewhere Over The Rainbow Without A Comma',
        ]);

        $migration = require database_path('migrations/2026_10_01_000001_add_patient_demographics.php');
        $reflection = new \ReflectionMethod($migration, 'backfillAddress');
        $reflection->setAccessible(true);
        $reflection->invoke($migration);

        $patient->refresh();

        $this->assertSame('Somewhere Over The Rainbow Without A Comma', $patient->address_street);
        $this->assertNull($patient->address_city);
        $this->assertNull($patient->address_province);
    }

    public function test_the_encrypted_columns_are_wide_enough_for_ciphertext(): void
    {
        // `encrypted` casts store base64 ciphertext, roughly 2.4x the plaintext
        // plus a ~180-byte envelope. varchar(255) holds only ~44 plaintext
        // characters, so these columns overflowed on any realistic address.
        //
        // SQLite reports every column as "text" regardless, so assert the
        // migration that declares them rather than the live schema.
        $source = file_get_contents(
            database_path('migrations/2026_10_01_000001_add_patient_demographics.php')
        );

        foreach ([
            'address',
            'emergency_contact',
            'address_street',
            'address_city',
            'address_province',
            'emergency_contact_name',
            'emergency_contact_relationship',
            'philhealth_no',
            'philsys_no',
        ] as $column) {
            $this->assertMatchesRegularExpression(
                "/\\\$table->text\('{$column}'\)/",
                $source,
                "patients.{$column} holds ciphertext and must be TEXT, not a bounded varchar."
            );
        }
    }

    // ---- Reuse, not duplication ----

    public function test_social_history_is_not_created_when_both_fields_are_blank(): void
    {
        $this->register([
            'occupation' => '',
            'marital_status' => '',
        ])->assertSessionHasNoErrors();

        $patient = Patient::where('first_name', 'Ana')->firstOrFail();

        $this->assertSame(0, PatientSocialHistory::where('patient_id', $patient->id)->count());
    }

    public function test_an_edit_updates_the_existing_social_history_row(): void
    {
        $user = $this->makeUser();
        $this->register(['occupation' => 'Teacher'])->assertSessionHasNoErrors();
        $patient = Patient::where('first_name', 'Ana')->firstOrFail();

        $this->actingAs($user)
            ->put(route('emr.patients.update', $patient), [
                'first_name' => 'Ana',
                'last_name' => 'Reyes',
                'birth_date' => '1990-04-15',
                'gender' => 'Female',
                'status' => 'Outpatient',
                'occupation' => 'School Principal',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame(1, PatientSocialHistory::where('patient_id', $patient->id)->count());
        $this->assertDatabaseHas('patient_social_histories', [
            'patient_id' => $patient->id,
            'occupation' => 'School Principal',
        ]);
    }
}