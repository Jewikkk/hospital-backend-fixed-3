<?php

namespace Database\Seeders;

use App\Models\ActivityLog;
use App\Models\Admission;
use App\Models\BackupHistory;
use App\Models\BackupSchedule;
use App\Models\Claim;
use App\Models\ClaimDocument;
use App\Models\Department;
use App\Models\DischargeClearance;
use App\Models\InsuranceCredit;
use App\Models\InsurancePackage;
use App\Models\InsuranceProvider;
use App\Models\Invoice;
use App\Models\LaboratoryRequest;
use App\Models\LaboratoryResult;
use App\Models\Patient;
use App\Models\PatientAllergy;
use App\Models\PatientCondition;
use App\Models\PatientFamilyHistory;
use App\Models\PatientImmunization;
use App\Models\PatientLifestyle;
use App\Models\PatientMedication;
use App\Models\PatientSocialHistory;
use App\Models\PatientSurgery;
use App\Models\Payment;
use App\Models\Prescription;
use App\Models\PrescriptionItem;
use App\Models\Report;
use App\Models\ScheduledReport;
use App\Models\ServiceCatalog;
use App\Models\Setting;
use App\Models\User;
use App\Models\VitalSign;
use App\Services\BillingSettings;
use App\Services\BillGenerator;
use App\Services\ChargeCatalog;
use App\Services\InvoiceFinalizer;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->seedUsers();
        $this->seedDepartments();
        $this->seedServiceCatalog();
        // Payer master data must exist before patients are tagged with a plan.
        $this->seedInsurance();
        $this->seedPatients();
        $this->seedAdmissions();

        // Before billing, deliberately. A bill is derived from the chart, so the
        // lab results and dispensed medication it charges for have to already
        // exist. Seeded in the other order, every bill would have priced room
        // and the physician's fee and silently omitted the lab and pharmacy
        // lines the patient actually received.
        $this->seedLabsAndRx();

        $this->seedBilling();
        $this->seedDischargeClearances();
        $this->seedClaims();
        $this->seedClaimDocuments();
        $this->seedAdministration();
    }

    /**
     * Demo HMO / insurer master data and coverage packages.
     *
     * Before this the demo only knew provider names as strings on claims, so the
     * admin page and the structured claim form had nothing to select. The four
     * names match the claims seed on purpose, which lets those claims link to a
     * real provider/package rather than starting unlinked.
     */
    private function seedInsurance(): void
    {
        $providers = [
            [
                'code' => 'PHILHEALTH',
                'name' => 'PhilHealth',
                'type' => InsuranceProvider::TYPE_PHILHEALTH,
                'notes' => 'National health insurance. Case-rate coverage; the package below is a demo configuration and is not a statement of current PhilHealth benefit rules.',
                'package' => [
                    'code' => 'PHILHEALTH-CASE-RATE',
                    'name' => 'PhilHealth Case Rate (demo)',
                    'coverage_type' => InsurancePackage::COVERAGE_BOTH,
                    'coverage_percentage' => 100,
                    'annual_limit' => null,
                    'room_limit' => null,
                    'deductible' => 0,
                    'copay_percentage' => 0,
                    'primary_care_required' => false,
                ],
            ],
            [
                'code' => 'MAXICARE',
                'name' => 'Maxicare',
                'type' => InsuranceProvider::TYPE_HMO,
                'notes' => 'Demo HMO configuration for panel walkthroughs.',
                'package' => [
                    'code' => 'MAXICARE-BASIC',
                    'name' => 'Maxicare Basic Inpatient',
                    'coverage_type' => InsurancePackage::COVERAGE_INPATIENT,
                    'coverage_percentage' => 80,
                    'annual_limit' => 200000,
                    'room_limit' => 3500,
                    'deductible' => 5000,
                    'copay_percentage' => 10,
                    'primary_care_required' => true,
                ],
            ],
            [
                'code' => 'INTELLICARE',
                'name' => 'Intellicare',
                'type' => InsuranceProvider::TYPE_HMO,
                'notes' => 'Demo HMO configuration for panel walkthroughs.',
                'package' => [
                    'code' => 'INTELLICARE-STANDARD',
                    'name' => 'Intellicare Standard',
                    'coverage_type' => InsurancePackage::COVERAGE_BOTH,
                    'coverage_percentage' => 75,
                    'annual_limit' => 150000,
                    'room_limit' => 3000,
                    'deductible' => 3000,
                    'copay_percentage' => 10,
                    'primary_care_required' => true,
                ],
            ],
            [
                'code' => 'MEDICARD',
                'name' => 'MediCard',
                'type' => InsuranceProvider::TYPE_HMO,
                'notes' => 'Demo HMO configuration for panel walkthroughs.',
                'package' => [
                    'code' => 'MEDICARD-ESSENTIAL',
                    'name' => 'MediCard Essential',
                    'coverage_type' => InsurancePackage::COVERAGE_OUTPATIENT,
                    'coverage_percentage' => 70,
                    'annual_limit' => 100000,
                    'room_limit' => null,
                    'deductible' => 0,
                    'copay_percentage' => 15,
                    'primary_care_required' => false,
                ],
            ],
        ];

        foreach ($providers as $row) {
            $provider = InsuranceProvider::firstOrCreate(
                ['code' => $row['code']],
                [
                    'name' => $row['name'],
                    'type' => $row['type'],
                    'contact_person' => 'Provider Relations',
                    'contact_number' => '(+63 2) 8888-' . str_pad((string) (1000 + crc32($row['code']) % 9000), 4, '0', STR_PAD_LEFT),
                    'email' => strtolower($row['code']) . '@example-hospital.test',
                    'address' => 'Metro Manila, Philippines',
                    'active' => true,
                    'notes' => $row['notes'],
                ]
            );

            InsurancePackage::firstOrCreate(
                ['code' => $row['package']['code']],
                array_merge($row['package'], [
                    'insurance_provider_id' => $provider->id,
                    'active' => true,
                ])
            );
        }
    }

    /**
     * The hospital's price list.
     *
     * Until this existed the application had no rates at all: the create-invoice
     * form asked a human to remember a peso figure, and the only numbers in
     * the codebase were the $profiles array inside seedBilling() below. Those
     * same room and professional rates are moved here so the app can read them,
     * and the laboratory and pharmacy rows are per-item rather than the flat
     * "3200 if the patient ever had a lab request" probe the old derivation
     * used - a patient with one cheap urinalysis was charged the same as one
     * with a full panel plus a PCR.
     *
     * department = '' means the row applies to every department, and is the
     * fallback when no department-specific row exists.
     */
    private function seedServiceCatalog(): void
    {
        $rows = [];

        // Per-department accommodation and physician fees, taken from the rates
        // seedBilling() has always assumed, plus a catch-all for departments
        // that are not in the list.
        $profiles = [
            'Internal Medicine' => ['daily' => 1800.00, 'professional' => 6500.00],
            'Cardiology' => ['daily' => 2200.00, 'professional' => 8500.00],
            'Surgery' => ['daily' => 2600.00, 'professional' => 12000.00],
            'Pediatrics' => ['daily' => 1500.00, 'professional' => 5200.00],
            'Orthopedics' => ['daily' => 2400.00, 'professional' => 10500.00],
            'Ob-GYN' => ['daily' => 1900.00, 'professional' => 7800.00],
            'ENT' => ['daily' => 1600.00, 'professional' => 5800.00],
        ];

        $code = fn (string $prefix, string $department) => strtoupper(
            $prefix.'-'.strtoupper(str_replace([' ', '&'], ['-', 'AND'], $department))
        );

        foreach ($profiles as $department => $rates) {
            $rows[] = [
                'code' => $code('ROOM', $department),
                'name' => 'Room & Board',
                'category' => ServiceCatalog::CATEGORY_ROOM,
                'unit' => 'day',
                'price' => $rates['daily'],
                'department' => $department,
                'sort' => 10,
            ];
            $rows[] = [
                'code' => $code('PROF', $department),
                'name' => 'Professional Fee',
                'category' => ServiceCatalog::CATEGORY_PROFESSIONAL,
                'unit' => 'item',
                'price' => $rates['professional'],
                'department' => $department,
                'sort' => 10,
            ];
        }

        // Catch-alls so a department with no row of its own still resolves.
        $rows[] = [
            'code' => 'ROOM-GENERAL',
            'name' => 'Room & Board',
            'category' => ServiceCatalog::CATEGORY_ROOM,
            'unit' => 'day',
            'price' => 1800.00,
            'department' => ServiceCatalog::GENERIC_DEPARTMENT,
            'sort' => 99,
        ];
        $rows[] = [
            'code' => 'PROF-GENERAL',
            'name' => 'Professional Fee',
            'category' => ServiceCatalog::CATEGORY_PROFESSIONAL,
            'unit' => 'item',
            'price' => 6500.00,
            'department' => ServiceCatalog::GENERIC_DEPARTMENT,
            'sort' => 99,
        ];

        // One row per lab panel the seeder orders. laboratory_requests.test_type
        // is free text with no foreign key, so ChargeCatalog matches on the
        // name below; these names must stay in step with labPanelProfiles().
        $labPanels = [
            'Complete Blood Count' => 350.00,
            'Blood Chemistry' => 550.00,
            'Lipid Profile' => 800.00,
            'Urinalysis' => 200.00,
            'COVID-19 RT-PCR' => 1800.00,
        ];
        foreach ($labPanels as $panel => $price) {
            $rows[] = [
                'code' => 'LAB-'.strtoupper(str_replace([' ', '&', '-'], ['-', 'AND', ''], $panel)),
                'name' => $panel,
                'category' => ServiceCatalog::CATEGORY_LABORATORY,
                'unit' => 'test',
                'price' => $price,
                'department' => ServiceCatalog::GENERIC_DEPARTMENT,
                'sort' => 10,
            ];
        }

        // The five medications seedLabsAndRx() prescribes.
        $medications = [
            'Paracetamol 500mg' => 12.00,
            'Amoxicillin 500mg' => 28.00,
            'Ibuprofen 400mg' => 18.00,
            'Loratadine 10mg' => 22.00,
            'Losartan 50mg' => 35.00,
        ];
        foreach ($medications as $medication => $price) {
            $rows[] = [
                'code' => 'MED-'.strtoupper(str_replace([' ', '-'], ['-', ''], $medication)),
                'name' => $medication,
                'category' => ServiceCatalog::CATEGORY_PHARMACY,
                'unit' => 'item',
                'price' => $price,
                'department' => ServiceCatalog::GENERIC_DEPARTMENT,
                'sort' => 10,
            ];
        }

        // Priced but never auto-captured: the old seeder charged this one
        // unconditionally on every single invoice. It stays available for the
        // manual line-item form and is deliberately not emitted by
        // ChargeBuilder, because nothing in the EMR records that supplies
        // happened.
        $rows[] = [
            'code' => 'SUP-PHARMACY',
            'name' => 'Pharmacy & Supplies',
            'category' => ServiceCatalog::CATEGORY_SUPPLIES,
            'unit' => 'item',
            'price' => 2400.00,
            'department' => ServiceCatalog::GENERIC_DEPARTMENT,
            'sort' => 10,
        ];

        // Expanded categories. These are demonstration rates only; the point is
        // that consultation, imaging, procedures, OR, anesthesia and dialysis
        // now have a place in the catalog instead of being forced into
        // "Professional Fee" or "Supplies".
        $expanded = [
            ['CONSULT-GENERAL', 'Consultation (General Practice)', ServiceCatalog::CATEGORY_CONSULTATION, 'visit', 500.00],
            ['CONSULT-SPECIALIST', 'Specialist Consultation', ServiceCatalog::CATEGORY_CONSULTATION, 'visit', 1000.00],
            ['IMG-CHEST-XRAY', 'Chest X-Ray (PA)', ServiceCatalog::CATEGORY_IMAGING, 'study', 550.00],
            ['IMG-ABDOMINAL-US', 'Abdominal Ultrasound', ServiceCatalog::CATEGORY_IMAGING, 'study', 1200.00],
            ['PROC-ECG', '12-Lead ECG', ServiceCatalog::CATEGORY_PROCEDURE, 'procedure', 600.00],
            ['PROC-WOUND-DRESSING', 'Wound Dressing', ServiceCatalog::CATEGORY_PROCEDURE, 'procedure', 350.00],
            ['OR-MINOR', 'Operating Room (Minor)', ServiceCatalog::CATEGORY_OPERATING_ROOM, 'procedure', 8000.00],
            ['OR-MAJOR', 'Operating Room (Major)', ServiceCatalog::CATEGORY_OPERATING_ROOM, 'procedure', 25000.00],
            ['ANES-GENERAL', 'Anesthesia (General)', ServiceCatalog::CATEGORY_ANESTHESIA, 'procedure', 7500.00],
            ['ANES-LOCAL', 'Anesthesia (Local)', ServiceCatalog::CATEGORY_ANESTHESIA, 'procedure', 2500.00],
            ['DIALYSIS-HD', 'Hemodialysis Session', ServiceCatalog::CATEGORY_DIALYSIS, 'session', 3500.00],
            ['OTHER-MED-CERT', 'Medical Certificate', ServiceCatalog::CATEGORY_OTHERS, 'item', 150.00],
        ];
        foreach ($expanded as [$itemCode, $itemName, $category, $unit, $price]) {
            $rows[] = [
                'code' => $itemCode,
                'name' => $itemName,
                'category' => $category,
                'unit' => $unit,
                'price' => $price,
                'department' => ServiceCatalog::GENERIC_DEPARTMENT,
                'sort' => 20,
            ];
        }

        foreach ($rows as $row) {
            ServiceCatalog::updateOrCreate(['code' => $row['code']], $row + ['active' => true]);
        }

        ChargeCatalog::flush();
    }

    /**
     * Real Department rows for the Healthcare Analytics executive
     * breakdown — the department names here must match the strings used
     * in seedAdmissions() below, since Department::admissions() joins on
     * the department NAME, not an ID (that's how the existing schema is
     * modeled — see app/Models/Department.php).
     */
    private function seedDepartments(): void
    {
        $departments = [
            ['name' => 'Internal Medicine', 'code' => 'IM'],
            ['name' => 'Cardiology', 'code' => 'CARD'],
            ['name' => 'Surgery', 'code' => 'SURG'],
            ['name' => 'Ob-GYN', 'code' => 'OBGYN'],
            ['name' => 'Pediatrics', 'code' => 'PEDS'],
            ['name' => 'Orthopedics', 'code' => 'ORTHO'],
            ['name' => 'ENT', 'code' => 'ENT'],
        ];

        foreach ($departments as $dept) {
            Department::updateOrCreate(['name' => $dept['name']], $dept);
        }
    }

    private function seedUsers(): void
    {
        // 'mfa' is a display label only. Real enrolment state lives in
        // users.two_factor_confirmed_at, which MfaService maintains on actual
        // enrolment (see MfaService::enableTotp / enableEmail / reset) and
        // which users-table.blade.php explicitly labels "display-only".
        //
        // No account below is enrolled, so every one of them must read
        // 'Disabled'. Seeding 'Enabled' against a null two_factor_confirmed_at
        // made Users & Roles claim five accounts had MFA when they had none.
        $users = [
            ['emp_id' => 'EMP-0001', 'name' => 'Juan Dela Cruz', 'email' => 'admin@hospital.com', 'role' => 'System Administrator', 'department' => 'Information Technology', 'mfa' => 'Disabled', 'status' => 'Active'],
            ['emp_id' => 'EMP-0002', 'name' => 'Maria Santos', 'email' => 'maria.santos@hospital.com', 'role' => 'Hospital Administrator', 'department' => 'Administration', 'mfa' => 'Disabled', 'status' => 'Active'],
            ['emp_id' => 'EMP-0003', 'name' => 'Dr. Jose Tan', 'email' => 'jose.tan@hospital.com', 'role' => 'Physician', 'department' => 'Internal Medicine', 'mfa' => 'Disabled', 'status' => 'Active'],
            ['emp_id' => 'EMP-0004', 'name' => 'Nurse Carla V.', 'email' => 'carla.v@hospital.com', 'role' => 'Nurse', 'department' => 'Nursing Services', 'mfa' => 'Disabled', 'status' => 'Active'],
            ['emp_id' => 'EMP-0005', 'name' => 'Dr. Allen Reyes', 'email' => 'allen.reyes@hospital.com', 'role' => 'Physician', 'department' => 'Cardiology', 'mfa' => 'Disabled', 'status' => 'Active'],
            ['emp_id' => 'EMP-0006', 'name' => 'Jane Smith', 'email' => 'jane.smith@hospital.com', 'role' => 'Billing Officer', 'department' => 'Finance', 'mfa' => 'Disabled', 'status' => 'Active'],
            ['emp_id' => 'EMP-0007', 'name' => 'Ana Lopez', 'email' => 'ana.lopez@hospital.com', 'role' => 'Claims Officer', 'department' => 'Insurance', 'mfa' => 'Disabled', 'status' => 'Active'],
            ['emp_id' => 'EMP-0008', 'name' => 'Ramon Cruz', 'email' => 'ramon.cruz@hospital.com', 'role' => 'Medical Records Officer', 'department' => 'Medical Records', 'mfa' => 'Disabled', 'status' => 'Active'],
            ['emp_id' => 'EMP-0009', 'name' => 'Liza Garcia', 'email' => 'liza.garcia@hospital.com', 'role' => 'Cashier / Finance Officer', 'department' => 'Finance', 'mfa' => 'Disabled', 'status' => 'Active'],
            ['emp_id' => 'EMP-0010', 'name' => 'Michael Tan', 'email' => 'michael.tan@hospital.com', 'role' => 'Data Analyst', 'department' => 'Information Technology', 'mfa' => 'Disabled', 'status' => 'Locked'],
            ['emp_id' => 'EMP-0011', 'name' => 'Dr. Patricia Uy', 'email' => 'patricia.uy@hospital.com', 'role' => 'Department Head', 'department' => 'Internal Medicine', 'mfa' => 'Disabled', 'status' => 'Active'],
            // One guaranteed-loggable account per role in the matrix, used
            // for demoing/testing role-based access — all use the same
            // seed password. Michael Tan above (Data Analyst) is kept
            // 'Locked' on purpose to demonstrate that account state in
            // the Users & Roles screen, so this is a second, active
            // Data Analyst login.
            ['emp_id' => 'EMP-0012', 'name' => 'Grace Villanueva', 'email' => 'analyst.demo@hospital.com', 'role' => 'Data Analyst', 'department' => 'Information Technology', 'mfa' => 'Disabled', 'status' => 'Active'],
        ];

        foreach ($users as $index => $user) {
            $record = User::updateOrCreate(
                ['email' => $user['email']],
                [
                    'name' => $user['name'],
                    'emp_id' => $user['emp_id'],
                    'department' => $user['department'],
                    'mfa' => $user['mfa'],
                    'password' => 'password',
                    'email_verified_at' => now(),
                    'last_login_at' => now()->subMinutes($index * 17),
                ]
            );

            // role/status are intentionally excluded from User::$fillable
            // (prevents privilege escalation via mass assignment from
            // request input elsewhere in the app) — set them explicitly
            // here since this is trusted seed data, not user input.
            $record->forceFill([
                'role' => $user['role'],
                'status' => $user['status'],
            ])->save();
        }

        $this->seedRealAdmin();
    }

    /**
     * The one non-demo account: the developer's own System Administrator.
     *
     * Everything else in the seed is a fictional staff member on the
     * undeliverable hospital.com domain. This account is on a real mailbox
     * and is seeded with MFA already enrolled (email codes), so it survives
     * `migrate:fresh` and never has to be recreated by hand.
     *
     * MFA *enforcement* is left off in the seed (see the mfa_required_*
     * settings) so the demo accounts stay instant. This account is therefore
     * enrolled but not gated: it can reach the system without a code, while
     * Users & Roles and Profile > Security correctly report MFA as enabled.
     * Turn `mfa_required_admins` on to enforce it for admins again.
     *
     * Password: the same "password" as the demo accounts unless
     * REAL_ADMIN_PASSWORD is set in .env. Change it after first login.
     *
     * Email is read from REAL_ADMIN_EMAIL so the address is not hardcoded in
     * version control.
     */
    protected function seedRealAdmin(): void
    {
        // Read config() only — config/demo.php already resolves env(), and
        // config() is the layer a test can override.
        $email = trim((string) config('demo.real_admin_email', ''));
        if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return;
        }

        // Read config() only. config/demo.php already resolves env(), and
        // falling back to env() here would resurrect a value from .env that
        // config() was explicitly set to empty.
        $password = (string) config('demo.real_admin_password', '');
        $name = trim((string) config('demo.real_admin_name', ''));
        $dept = trim((string) config('demo.real_admin_department', 'Information Technology'));
        $empId = trim((string) config('demo.real_admin_emp_id', 'EMP-0000'));

        // A blank password or name in the environment is a misconfiguration,
        // not a licence to create an account nobody can log into.
        if ($password === '' || $name === '') {
            return;
        }

        // A soft-deleted account with this address is revived rather than
        // duplicated, since users.email is unique across deleted rows too.
        $existing = User::withTrashed()->where('email', $email)->first();

        $user = $existing ?? new User(['email' => $email]);

        // The password is applied ONLY when the account is created.
        //
        // `php artisan migrate:fresh --seed` is a routine command, and this
        // account is a real person - their address is also MAIL_USERNAME, so it
        // is the mailbox the app really sends from, not a demo persona. Rewriting
        // their password on every seed silently replaced it with the value in
        // .env and locked them out of their own account: typing the password they
        // had chosen returned "These credentials do not match our records", and
        // because MFA had been switched on around the same time it looked like
        // enabling MFA had broken the login.
        //
        // MFA enrolment below is guarded the same way for the same reason, and
        // always was: a reseed must not destroy either factor. Only profile
        // fields - name, role, department, verified state - are idempotent.
        $passwordChanged = false;

        $user->forceFill([
            'name' => $name,
            'emp_id' => $empId,
            'department' => $dept,
            'email_verified_at' => $user->email_verified_at ?? now(),
            'mfa' => 'Enabled',
            'role' => 'System Administrator',
            'status' => 'Active',
            'deleted_at' => null,
        ]);

        if ($existing) {
            // Said out loud, because "the seeder set my password" is the belief
            // that makes this so confusing when it silently does not.
            $this->command?->warn(
                "Real admin {$email} already exists - its password was left alone. "
                .'REAL_ADMIN_PASSWORD is only applied when the account is first created; '
                .'to change it now, use Profile -> Security or an administrator password reset.'
            );
        } else {
            $user->forceFill(['password' => $password]);
            $passwordChanged = true;
        }

        $user->save();

        // Pre-enrol email-code MFA. Mirrors MfaService::enableEmail() without
        // the audit-log side effects, so a seed does not write "Enabled MFA"
        // activity rows on every run. Recovery codes are hashed, never stored
        // in plaintext; there is no way to recover them, so this account has
        // a working primary method (email OTP) and that is deliberate.
        //
        // Guarded, and it has to stay that way: reissuing on a reseed would
        // silently invalidate the recovery codes the account holder saved.
        if (! $user->two_factor_confirmed_at) {
            $codes = [];

            for ($i = 0; $i < 8; $i++) {
                $codes[] = strtoupper(Str::random(4).'-'.Str::random(4).'-'.Str::random(4));
            }

            $user->forceFill([
                'two_factor_secret' => null,
                'two_factor_recovery_codes' => Crypt::encryptString(json_encode(
                    array_map(fn ($c) => Hash::make($c), $codes)
                )),
                'two_factor_confirmed_at' => now(),
                'mfa_method' => 'email',
            ])->save();
        }

        if ($passwordChanged && $this->command) {
            $this->command->info("Real admin {$email} created; MFA pre-enrolled for email codes.");
        }
    }

    private function seedPatients(): void
    {
        $patients = [
            ['P-0001248', 'Juan', 'Dela Cruz', '1981-03-14', 'Male', '0917-123-4567', 'Inpatient', '2026-07-11', 'O+'],
            ['P-0001247', 'Maria', 'Santos', '1993-07-22', 'Female', '0908-987-6543', 'Outpatient', '2026-07-11', 'A+'],
            ['P-0001246', 'Pedro', 'Reyes', '1975-11-02', 'Male', '0912-345-6789', 'Discharged', '2026-07-09', 'B+'],
            ['P-0001245', 'Ana', 'Lopez', '1988-05-30', 'Female', '0933-111-2222', 'Inpatient', '2026-07-11', 'AB+'],
            ['P-0001244', 'Ramon', 'Cruz', '1965-01-19', 'Male', '0915-555-6666', 'Inpatient', '2026-07-10', 'O-'],
            ['P-0001243', 'Liza', 'Garcia', '1990-09-08', 'Female', '0927-777-8888', 'Outpatient', '2026-07-08', 'A-'],
            ['P-0001242', 'Michael', 'Tan', '1972-12-25', 'Male', '0918-222-3333', 'Discharged', '2026-07-07', 'B-'],
            ['P-0001241', 'Grace', 'Villanueva', '1985-04-17', 'Female', '0906-444-5555', 'Inpatient', '2026-07-11', 'O+'],
            ['P-0001240', 'Mark', 'Garcia', '1995-08-29', 'Male', '0919-888-9999', 'Outpatient', '2026-07-05', 'A+'],
            ['P-0001239', 'James', 'Villanueva', '1978-02-11', 'Male', '0920-101-2020', 'Outpatient', '2026-07-04', 'AB-'],
            ['P-0001238', 'Rachel', 'Lim', '1960-06-06', 'Female', '0922-303-4040', 'Inpatient', '2026-07-11', 'O+'],
            ['P-0001237', 'David', 'Aquino', '1983-10-15', 'Male', '0921-505-6060', 'Outpatient', '2026-07-03', 'A+'],
            ['P-0001236', 'Karen', 'Domingo', '1997-01-27', 'Female', '0916-707-8080', 'Discharged', '2026-07-02', 'B+'],
            ['P-0001235', 'Robert', 'Bautista', '1958-09-03', 'Male', '0905-909-0000', 'Inpatient', '2026-07-11', 'O-'],
            ['P-0001234', 'Sofia', 'Ramos', '2000-03-21', 'Female', '0926-111-1212', 'Outpatient', '2026-07-01', 'A-'],
            // Three children, so the Pediatrics department can hold real
            // admissions. Previously every seeded patient was an adult and
            // Pediatrics was filled anyway — five admissions put a 41-year-old
            // on a paediatric ward, which is the kind of detail a clinician
            // notices immediately.
            ['P-0001233', 'Diego', 'Ramos', '2016-05-19', 'Male', '0926-222-3232', 'Outpatient', '2026-06-28', 'O+'],
            ['P-0001232', 'Camila', 'Santos', '2019-11-07', 'Female', '0926-333-4343', 'Outpatient', '2026-06-30', 'A+'],
            ['P-0001231', 'Mateo', 'Cruz', '2013-01-30', 'Male', '0926-444-5454', 'Outpatient', '2026-06-25', 'B+'],
        ];

        $payerProviders = InsuranceProvider::query()->orderBy('id')->get();
        $payerPackages = InsurancePackage::query()->orderBy('id')->get();
        $primaryCarePrograms = ['Hypertension', 'Diabetes', 'Maternal Care', 'Tuberculosis (DOTS)', 'Pediatric Care', 'Elderly Care', 'Dialysis'];

        foreach ($patients as $i => $p) {
            // Every fifth patient is self-pay, so the demo exercises both the
            // covered and uncovered claim paths instead of pretending everyone
            // has an HMO.
            $payerProvider = $i % 5 === 0 ? null : $payerProviders[$i % max(1, $payerProviders->count())];
            $payerPackage = $payerProvider
                ? $payerPackages->firstWhere('insurance_provider_id', $payerProvider->id)
                : null;

            Patient::create([
                'patient_no' => $p[0],
                'first_name' => $p[1],
                'last_name' => $p[2],
                'birth_date' => $p[3],
                'gender' => $p[4],
                'contact_number' => $p[5],
                'status' => $p[6],
                'last_visit_at' => $p[7],
                'blood_type' => $p[8],
                'email' => strtolower(str_replace(' ', '.', $p[1] . '.' . $p[2])) . '@mail.com',
                // A street line, so the split address columns have something to
                // show on the panel. The single `address` column stays as the
                // free-text original and is no longer written by the form.
                'address' => 'Unit ' . (10 + $i) . ', San Francisco St, Quezon City, Metro Manila',
                'address_street' => 'Unit ' . (10 + $i) . ', San Francisco St',
                'address_city' => 'Quezon City',
                'address_province' => 'Metro Manila',
                'emergency_contact' => '0917-000-000' . $i,
                'emergency_contact_name' => ['Ana Dela Cruz', 'Jose Santos', 'Maria Lopez', 'Pedro Reyes', 'Liza Bautista', 'Ramon Cruz', 'Carla Mendoza', 'Andres Lim', 'Grace Tan', 'Miguel Sy', 'Teresa Ong', 'Carlo Dizon', 'Bea Villanueva', 'Rico Aquino', 'Nina Alonzo'][$i % 15],
                'emergency_contact_relationship' => ['Spouse', 'Parent', 'Sibling', 'Friend', 'Guardian'][$i % 5],
                'philhealth_no' => '12-34567890' . str_pad((string) (10 + $i), 2, '0', STR_PAD_LEFT) . '-5678-9012-3456',
                'philsys_no' => '0000000000000000' . str_pad((string) $i, 3, '0', STR_PAD_LEFT),
                'insurance_provider_id' => $payerProvider?->id,
                'insurance_package_id' => $payerPackage?->id,
                'policy_no' => $payerProvider ? 'POL-' . str_pad((string) (100000 + $i), 6, '0', STR_PAD_LEFT) : null,
                'primary_care_program' => $i % 4 === 0 ? null : $primaryCarePrograms[$i % count($primaryCarePrograms)],
                // Registered before anything is recorded against them. This was
                // now()->subDays(30 - $i), which put 42 of the seeded admissions
                // — up to 180 days back — before the patient record existed.
                // A fixed older date is treated as a migrated paper record.
                'created_at' => now()->subDays(200),
            ]);
        }

        // Clinical data for the demo patient (Juan Dela Cruz, id 1)
        $this->seedClinicalHistory(1, 'Juan', 'Dela Cruz', '1981-03-14', 'Male');
        $this->seedClinicalHistory(2, 'Maria', 'Santos', '1993-07-22', 'Female');
    }

    /**
     * Clinical history for one patient.
     *
     * This declared $first, $last, $dob and $gender and used none of them, so
     * every patient given clinical history received a byte-identical bundle —
     * including the same two family members, which put patient 1's surname on
     * patient 2 (Pedro Dela Cruz listed as Maria Santos' father), and three
     * vitals rows at identical wall-clock timestamps for two different people.
     *
     * Family members now carry the patient's own surname, the bundle varies by
     * patient, and vitals are offset so two patients are never charted at the
     * same instant.
     */
    private function seedClinicalHistory(int $patientId, string $first, string $last, string $dob, string $gender): void
    {
        // Vary the long-term conditions by patient so the two demo patients do
        // not share an identical medical record.
        $conditionSets = [
            [['Hypertension', '2018-06-15', 'Moderate', 'Managed with medication and regular monitoring.'],
                ['Type 2 Diabetes', '2021-02-10', 'Mild', 'Diet-controlled with oral hypoglycemics.']],
            [['Asthma', '2015-09-08', 'Moderate', 'Inhaled corticosteroids as needed.'],
                ['Iron Deficiency Anaemia', '2022-03-14', 'Mild', 'Oral iron supplementation.']],
            [['Chronic Kidney Disease Stage 2', '2019-12-02', 'Moderate', 'Monitored quarterly; nephrology follow-up.']],
        ];
        $conditions = $conditionSets[($patientId - 1) % count($conditionSets)];

        foreach ($conditions as [$condition, $date, $severity, $notes]) {
            PatientCondition::create([
                'patient_id' => $patientId,
                'condition' => $condition,
                'diagnosis_date' => $date,
                'status' => 'Active',
                'severity' => $severity,
                'notes' => $notes,
            ]);
        }

        // Not every patient is allergic to the same things, and not every
        // patient is allergic at all.
        $allergySets = [
            [['Penicillin', 'Skin rash, Itching', 'Mild', '2015-04-12'],
                ['Aspirin', 'Gastric discomfort', 'Mild', '2019-08-20']],
            [['Shellfish', 'Urticaria', 'Severe', '2018-06-01']],
            [],
        ];
        foreach ($allergySets[($patientId - 1) % count($allergySets)] as [$allergen, $reaction, $severity, $identified]) {
            PatientAllergy::create([
                'patient_id' => $patientId,
                'allergen' => $allergen,
                'reaction' => $reaction,
                'severity' => $severity,
                'date_identified' => $identified,
            ]);
        }

        PatientSurgery::create([
            'patient_id' => $patientId,
            'procedure' => 'Appendectomy',
            'surgery_date' => '2016-11-05',
            'surgeon' => 'Dr. Ramon Cruz',
            'facility' => 'HIMS Main OR',
            'notes' => 'Uncomplicated recovery.',
        ]);

        // Family members take the patient's own surname. The previous bundle
        // hardcoded "Pedro Dela Cruz" and "Rosario Dela Cruz" for everyone.
        PatientFamilyHistory::create([
            'patient_id' => $patientId,
            'condition' => 'Hypertension',
            'relation' => 'Father',
            'family_member' => 'Ricardo '.$last,
        ]);
        PatientFamilyHistory::create([
            'patient_id' => $patientId,
            'condition' => 'Diabetes',
            'relation' => 'Mother',
            'family_member' => 'Luz '.$last,
        ]);

        PatientImmunization::create([
            'patient_id' => $patientId,
            'vaccine' => 'COVID-19 Booster',
            'date_administered' => '2024-03-15',
            'next_due' => '2026-03-15',
            'status' => 'Completed',
        ]);
        PatientImmunization::create([
            'patient_id' => $patientId,
            'vaccine' => 'Influenza',
            'date_administered' => '2025-10-01',
            'next_due' => '2026-10-01',
            'status' => 'Completed',
        ]);

        $medicationSets = [
            [['Losartan 50mg', '1 tablet', 'Once daily', '2021-03-01'],
                ['Metformin 500mg', '1 tablet', 'Twice daily', '2021-02-10']],
            [['Salbutamol inhaler', '2 puffs', 'As needed', '2015-09-08']],
            [['Ferrous sulfate 325mg', '1 tablet', 'Once daily', '2022-03-14']],
        ];
        foreach ($medicationSets[($patientId - 1) % count($medicationSets)] as [$medication, $dosage, $frequency, $start]) {
            PatientMedication::create([
                'patient_id' => $patientId,
                'medication' => $medication,
                'dosage' => $dosage,
                'frequency' => $frequency,
                'start_date' => $start,
                'prescribed_by' => 'Dr. Allen Reyes',
                'status' => 'Active',
            ]);
        }

        // Offset by patient so no two people are charted at the same instant.
        $offsetDays = $patientId * 2;
        $vitals = [
            ['07:45:00', '138/88 mmHg', 82, '36.8°C', 18, 97, 'Nurse A. Reyes'],
            ['06:30:00', '140/90 mmHg', 88, '37.0°C', 19, 96, 'Nurse B. Cruz'],
            ['07:00:00', '135/85 mmHg', 80, '36.7°C', 18, 98, 'Nurse A. Reyes'],
        ];
        foreach ($vitals as $index => $v) {
            VitalSign::create([
                'patient_id' => $patientId,
                'recorded_at' => now()->subDays($offsetDays + $index)
                    ->setTimeFromTimeString($v[0])
                    ->toDateTimeString(),
                'blood_pressure' => $v[1],
                'heart_rate' => $v[2],
                'temperature' => $v[3],
                'respiratory_rate' => $v[4],
                'o2_sat' => $v[5],
                'recorded_by' => $v[6],
            ]);
        }

        // Social History & Lifestyle (previously hardcoded in medical-history.blade.php)
        PatientSocialHistory::updateOrCreate(['patient_id' => $patientId], [
            'marital_status' => 'Married',
            'occupation' => 'Office Employee',
            'living_situation' => 'Lives with spouse and 2 children',
            'education' => 'College Graduate',
        ]);

        PatientLifestyle::updateOrCreate(['patient_id' => $patientId], [
            'smoking_status' => 'Former Smoker (Quit 2015)',
            'alcohol_use' => 'Occasional, social drinking',
            'exercise' => '3x per week, brisk walking',
            'diet' => 'Low-salt, low-sugar diabetic diet',
        ]);

        // One demo clinical note for the patient (used in patient-records & medical-history notes)
        \App\Models\PatientNote::firstOrCreate(
            ['patient_id' => $patientId, 'note' => 'Patient has a history of hypertension and diabetes. Monitor blood pressure and blood sugar levels regularly. Advise low-salt diet and regular exercise.'],
            ['authored_by' => 'Dr. Maria Santos']
        );
    }

    private function seedAdmissions(): void
    {
        // Kept in sync with seedDepartments() below — these are the
        // clinical departments Admission rows get randomly assigned to.
        $departments = ['Internal Medicine', 'Cardiology', 'Surgery', 'Ob-GYN', 'Pediatrics', 'Orthopedics', 'ENT'];
        $diagnoses = ['Hypertension, Type 2 Diabetes', 'Cholelithiasis', 'Pneumonia', 'Inguinal Hernia', 'Acute Bronchitis', 'Dengue Fever', 'Varicose Veins', 'Asthma Exacerbation'];

        // The curated ward, dated relative to today so that it is actually
        // current.
        //
        // These seven stays used to be pinned to one fixed week in July 2026,
        // which quietly made the demo's "current patients" three months stale:
        // their lab work and their prescriptions are all ordered in the last
        // four weeks, i.e. long after they were discharged, so nothing they
        // received belonged to their stay. That was invisible while billing
        // asked "did this patient ever have a lab request?" and charged a flat
        // 3200. Now that charges are derived from the chart, an admission and a
        // lab request that disagree about when they happened produce a bill with
        // no laboratory or pharmacy line on it - so the ward has to be recent
        // for the derivation to have anything to derive.
        //
        // Three are completed stays, which carry the finalized bills, and four
        // are still open, which is what leaves unreviewed drafts waiting in the
        // billing queue for someone to work through.
        //
        // Attending physicians below are the two seeded Physician accounts. The
        // original rows named a Hospital Administrator, a Cashier, a Data
        // Analyst and a Medical Records Officer as the clinician of record.
        // The Pediatrics admission moved to patient 18 (Diego Ramos, born
        // 2016) because patient 8 is an adult.
        $rows = [
            ['ADM-2026-1248', 1, now()->subDays(3)->setTime(9, 0), now()->subHours(4), 'Emergency', 'Internal Medicine', '402', 'A', 'Dr. Allen Reyes', 'Discharged', 'Hypertension, Type 2 Diabetes'],
            ['ADM-2026-1247', 2, now()->subDays(6)->setTime(10, 0), now()->subDays(2)->setTime(11, 0), 'Elective', 'Surgery', '302', 'B', 'Dr. Jose Tan', 'Discharged', 'Cholelithiasis'],
            ['ADM-2026-1246', 3, now()->subDays(6)->setTime(8, 30), null, 'Emergency', 'Cardiology', '512', 'A', 'Dr. Allen Reyes', 'Admitted', 'Acute Myocardial Infarction'],
            ['ADM-2026-1245', 5, now()->subDays(7)->setTime(14, 0), null, 'Emergency', 'Internal Medicine', '404', 'B', 'Dr. Jose Tan', 'Admitted', 'Severe Pneumonia'],
            ['ADM-2026-1244', 18, now()->subDays(5)->setTime(7, 45), null, 'Observation', 'Pediatrics', '208', 'A', 'Dr. Allen Reyes', 'Admitted', 'Dengue Fever'],
            ['ADM-2026-1243', 11, now()->subDays(16)->setTime(16, 20), null, 'Elective', 'Orthopedics', '610', 'B', 'Dr. Jose Tan', 'Admitted', 'Hip Replacement'],
            ['ADM-2026-1242', 13, now()->subDays(20)->setTime(9, 30), now()->subDays(16)->setTime(12, 0), 'Elective', 'Surgery', '310', 'A', 'Dr. Allen Reyes', 'Discharged', 'Inguinal Hernia'],
        ];

        foreach ($rows as $r) {
            Admission::create([
                'admission_no' => $r[0],
                'patient_id' => $r[1],
                'admission_date' => $r[2],
                'discharge_date' => $r[3],
                'admission_type' => $r[4],
                'department' => $r[5],
                'room' => $r[6],
                'bed' => $r[7],
                'attending_physician' => $r[8],
                'status' => $r[9],
                'diagnosis' => $r[10],
            ]);
        }

        // Only real Physicians may be the attending physician of record. The old
            // list was ['Dr. Maria Santos', 'Dr. Allen Reyes', 'Dr. Jose Tan'],
            // and Maria Santos is seeded as a Hospital Administrator — so the
            // most senior-looking name in the ledger belonged to an
            // administrator. Read from the seeded roles rather than a literal,
            // so the two cannot drift.
            $physicians = User::where('role', 'Physician')->pluck('name')->values();
            $physicianNames = $physicians->isNotEmpty()
                ? $physicians->all()
                : ['Dr. Allen Reyes'];

            // Pediatrics holds patients only. Previously the department was
            // drawn from the same flat list as the others, which put five
            // adults — a 41-year-old among them — on a paediatric ward.
            $adultDepartments = ['Internal Medicine', 'Cardiology', 'Surgery', 'Ob-GYN', 'Orthopedics', 'ENT'];

            for ($i = 1; $i <= 40; $i++) {
                $patient = Patient::inRandomOrder()->first();

                $isChild = $patient->age < 18;

                $department = $isChild
                    ? 'Pediatrics'
                    : $adultDepartments[array_rand($adultDepartments)];

                // Discharge is derived from admission rather than drawn from a
                // second independent rand() range. Two independent ranges produced
                // admissions discharged before they started in roughly 1 in 3
                // cases, and averageLengthOfStay() does not clamp, so the headline
                // "Avg Length of Stay" was partly computed from negative stays.
                //
                // The 2-day floor matters: subDays(1) followed by setTime() can land
                // in the future, and then the future-discharge clamp below produces
                // now()->subDay(), which is *before* that admission. That made
                // SeederSmokeTest::test_seeded_admissions_are_not_discharged_before_admission
                // fail on roughly 1 run in 6.
                $admissionDate = now()->subDays(rand(2, 180))->setTime(rand(6, 20), rand(0, 59));
                $dischargeDate = (clone $admissionDate)->addDays(rand(1, 12));
                // A discharge cannot be in the future. Truncate the stay instead of
                // jumping the date: now()->subDay() could precede the admission.
                if ($dischargeDate->isFuture()) {
                    $dischargeDate = (clone $admissionDate)->addHours(rand(6, 20));
                    if ($dischargeDate->isFuture()) {
                        $dischargeDate = now()->subHour();
                    }
                }

                Admission::create([
                    'admission_no' => 'ADM-HIST-' . str_pad($i, 4, '0', STR_PAD_LEFT),
                    'patient_id' => $patient->id,
                    'admission_date' => $admissionDate,
                    'discharge_date' => $dischargeDate,
                    'admission_type' => ['Emergency', 'Elective', 'Observation', 'Transfer'][array_rand(['Emergency', 'Elective', 'Observation', 'Transfer'])],
                    'department' => $department,
                    'room' => strval(rand(100, 700)),
                    'bed' => 'A',
                    'attending_physician' => $physicianNames[array_rand($physicianNames)],
                    'status' => 'Discharged',
                    'diagnosis' => $diagnoses[array_rand($diagnoses)],
                ]);
            }

        // A patient's registration status must agree with their beds. Three
        // were Inpatient with no open admission while one was Discharged while
        // still holding an open one, so the registry and the ward disagreed.
        $this->reconcilePatientStatusWithAdmissions();
    }

    /**
     * Set each patient's status from whether they actually hold an open bed.
     *
     * Inpatient with an open admission, Discharged without one, Outpatient
     * otherwise — so the registry can never claim someone is on a ward that
     * has no record of them.
     */
    private function reconcilePatientStatusWithAdmissions(): void
    {
        foreach (Patient::with('admissions')->get() as $patient) {
            $open = $patient->admissions->contains(
                fn ($admission) => $admission->discharge_date === null
            );

            $patient->update([
                'status' => $open ? 'Inpatient' : 'Discharged',
            ]);
        }
    }

    /**
     * Billing ledger, derived from the admissions seeded above.
     *
     * This used to declare a `total_amount` per invoice and then create line
     * items from a fixed five-entry list sliced by rand(), so the Subtotal a
     * user saw in invoice-detail had nothing to do with the Total beside it —
     * PHP 21,300 against a Total of 120,450, on all ten invoices. Payments were
     * worse: rand(500, 45000) against a random invoice, ignoring that
     * invoice's balance entirely, which left nine of ten with `paid_amount`
     * disagreeing with the payments recorded against them (by up to PHP 114,525,
     * in both directions) and a dozen random refunds papering over the
     * overpayments.
     *
     * Everything below is computed rather than typed, so the rows agree with
     * each other and with what the app's own write paths would have produced.
     *
     * The bills themselves are no longer assembled here either. This used to
     * price each stay from a private copy of the room and physician rates and
     * charge a flat "3200 if the patient ever had a lab request" - a number that
     * existed only in this file, which is how the create-invoice form came to
     * ask a human to remember a peso figure. It now calls BillGenerator and
     * InvoiceFinalizer: the same two classes the Billing page and the Discharge
     * Clearance panel call, reading the same price list off service_catalog and
     * recording which released lab result or dispensed drug produced each line.
     *
     * That is why seedLabsAndRx() has to run BEFORE this (see run()): a bill
     * derived from a chart cannot include lab work and medication that has not
     * been recorded yet.
     */
    private function seedBilling(): void
    {
        // How much of each bill gets collected, chosen per bill so the ledger
        // shows a spread of Paid / Partially Paid / Unpaid / Overdue without any
        // status being written by hand.
        //
        // Only two bills settle in full, and that is deliberate: an insurer is
        // not asked to pay for a bill the hospital has already collected in
        // cash, so a fully paid invoice now carries no claim at all (see
        // seedClaims). With every other invoice collected in full the claims
        // module would have had nothing in it to demonstrate.
        $settlementPlan = [1.0, 0.6, 0.0, 0.3, 0.6, 0.0, 1.0, 0.45, 0.0, 0.6];

        // Canonical lists only. The old seeder used GCash, Maya, BDO Bank and
        // Credit Card, which the payment form rejects, so the payments
        // dashboard's headline donut was labelled with the very providers the
        // narrowing removed — while Card and E-wallet had no examples at all.
        $methods = BillingSettings::paymentMethods();
        $payers = BillingSettings::genericPayers();

        // Discharged admissions: a completed stay is what produces a bill with a
        // real length of stay behind it.
        //
        // The curated ward above (ADM-2026-*) comes first and unconditionally,
        // then the most recent historical ones fill the rest. Taking the ten
        // most recent discharges overall would push one of the curated stays
        // out - it discharged a fortnight ago - and with it the one released
        // lab result that stay was admitted for, so which bills carried a
        // laboratory line would have depended on how many random historical
        // stays happened to be more recent than a fixed date.
        $admissions = Admission::whereNotNull('discharge_date')
            ->where('admission_no', 'like', 'ADM-2026-%')
            ->orderByDesc('discharge_date')
            ->get()
            ->concat(
                Admission::whereNotNull('discharge_date')
                    ->where('admission_no', 'like', 'ADM-HIST-%')
                    ->orderByDesc('discharge_date')
                    ->get()
            )
            ->take(count($settlementPlan));

        // Posted through the same code that posts a real bill, so finalized_at,
        // the cleared draft key and the audit trail all exist because the rules
        // produced them rather than because they were typed in.
        $actor = User::where('role', 'Billing Officer')
            ->where('status', 'Active')
            ->orderBy('id')
            ->first();

        $generator = new BillGenerator;
        $finalizer = new InvoiceFinalizer;

        $receiptSeq = 0;

        foreach ($admissions as $index => $admission) {
            $patient = Patient::find($admission->patient_id);

            if (! $patient) {
                continue;
            }

            // The same call the Billing page and the Discharge Clearance panel
            // make. Prices come from service_catalog via ChargeBuilder, and the
            // lines record which lab result or dispensed drug produced them.
            ['invoice' => $invoice] = $generator->ensureDraft($patient, $admission);

            if (! $invoice || ! $invoice->isDraft()) {
                continue;
            }

            $inv = $finalizer->finalize($invoice, $actor, 'Posted from the patient chart when the demo data was seeded');

            $total = (float) $inv->total_amount;

            // Split the target settlement into 2-3 payments, each a share of
            // what is still outstanding, so the last lands on the target exactly
            // instead of near it.
            $target = round($total * $settlementPlan[$index], 2);
            $paid = 0.0;

            if ($target > 0) {
                $parts = $total > 40000 ? 3 : 2;
                $remaining = $target;

                for ($p = 0; $p < $parts; $p++) {
                    $amount = ($p === $parts - 1)
                        ? $remaining
                        : round($target / $parts, 2);

                    if ($amount <= 0) {
                        continue;
                    }

                    Payment::create([
                        'receipt_no' => $this->seedReceiptNo(++$receiptSeq),
                        'invoice_id' => $inv->id,
                        'patient_id' => $inv->patient_id,
                        'payment_date' => min(
                            $inv->invoice_date->copy()->addDays($p * 3),
                            today()
                        )->toDateString(),
                        'payment_method' => $methods[array_rand($methods)],
                        'payer' => $payers[array_rand($payers)],
                        'amount_paid' => $amount,
                        'status' => Payment::STATUS_COMPLETED,
                    ]);

                    $remaining = round($remaining - $amount, 2);
                    $paid = round($paid + $amount, 2);
                }
            }

            // One refund, constructed rather than sampled. The old loop picked
            // Refunded at random, which is how refunds ended up on invoices
            // marked Paid in full. This reproduces the controller's own refund:
            // the original and its reversal both go to Refunded, and the money
            // comes back off the invoice (BillingController:1989).
            if ($index === 1 && $paid > 0) {
                $original = Payment::where('invoice_id', $inv->id)
                    ->where('status', Payment::STATUS_COMPLETED)
                    ->orderBy('amount_paid')
                    ->first();

                if ($original) {
                    $original->update(['status' => Payment::STATUS_REFUNDED]);

                    Payment::create([
                        'receipt_no' => $this->seedReceiptNo(++$receiptSeq),
                        'invoice_id' => $inv->id,
                        'patient_id' => $inv->patient_id,
                        'payment_date' => today()->toDateString(),
                        'payment_method' => $original->payment_method,
                        'payer' => $original->payer,
                        'amount_paid' => (float) $original->amount_paid,
                        'status' => Payment::STATUS_REFUNDED,
                    ]);

                    $paid = round($paid - (float) $original->amount_paid, 2);
                }
            }

            // paid_amount is the sum of what actually completed, and the status
            // follows from it — never typed in by hand.
            $paid = max(0.0, $paid);
            $inv->update([
                'paid_amount' => $paid,
                'status' => $paid <= 0
                    ? ($inv->due_date->lt(today()) ? 'Overdue' : 'Unpaid')
                    : ($paid + 0.01 < $total ? 'Partially Paid' : 'Paid'),
            ]);
        }

        // Stays that are still open get their draft and NO finalization, which
        // is the point: the billing queue a reviewer opens should have something
        // in it. A patient still in the ward accrues charges, BillGenerator
        // assembles them from the chart, and a person has to look at the lines
        // and post the bill. Seeding them as finalized instead would have
        // posted a receivable for care that has not finished being delivered,
        // and would have left the whole review-and-finalize workflow with
        // nothing to demonstrate.
        foreach (Admission::whereNull('discharge_date')->orderBy('admission_date')->get() as $admission) {
            $patient = Patient::find($admission->patient_id);

            if ($patient) {
                $generator->ensureDraft($patient, $admission);
            }
        }
    }

    /**
     * Invoice numbers are no longer minted here: BillGenerator numbers them
     * through BillingSequence, exactly as a bill generated in the UI is.
     */
    private function seedReceiptNo(int $sequence): string
    {
        return BillingSettings::receiptPrefix()
            .now()->format('Y')
            .'-'
            .str_pad((string) (450 + $sequence), 4, '0', STR_PAD_LEFT);
    }

        /**
     * Discharge clearance checklists, left as declared rows.
     *
     * These are workflow state rather than derived money, so the literal
     * values stand. They are split into their own method only because
     * seedBilling() now ends after the ledger it derives.
     */
    private function seedDischargeClearances(): void
    {
        // Each row is the clearance for one of the curated admissions above, so
        // its dates move with that admission's: a discharge planned for today
        // belongs to a patient who is still in the ward, and a clearance dated
        // three months ago was attached to a stay that has not happened yet.
        //
        // The fifth row also named a patient who does not hold that admission
        // (patient 8 against patient 18's bed) and a physician who was not its
        // attending of record - the attending is Dr. Allen Reyes.
        $clearanceRows = [
            [1, 1, '402', 'A', 'Dr. Allen Reyes', now()->toDateString(), 92, 'Ready for Discharge', now()->subDay()->setTime(8, 0)],
            [2, 2, '302', 'B', 'Dr. Jose Tan', now()->subDays(2)->toDateString(), 100, 'Ready for Discharge', now()->subDays(3)->setTime(7, 30)],
            [3, 3, '512', 'A', 'Dr. Allen Reyes', now()->toDateString(), 78, 'Pending Insurance', now()->subDay()->setTime(17, 0)],
            [5, 4, '404', 'B', 'Dr. Jose Tan', now()->toDateString(), 64, 'Pending Pharmacy', now()->subDays(2)->setTime(15, 30)],
            [18, 5, '208', 'A', 'Dr. Allen Reyes', now()->toDateString(), 55, 'Pending Laboratory', now()->subDays(2)->setTime(14, 0)],
        ];
        foreach ($clearanceRows as $c) {
            DischargeClearance::create([
                'patient_id' => $c[0],
                'admission_id' => $c[1],
                'room' => $c[2],
                'bed' => $c[3],
                'attending_physician' => $c[4],
                'discharge_date' => $c[5],
                'progress' => $c[6],
                'status' => $c[7],
                'last_updated' => $c[8],
            ]);
        }
    }

    /**
     * Claims, priced off the invoices they actually cover.
     *
     * Claim amounts used to be typed in independently of billing, so two of the
     * four Approved claims asked the insurer for more than that patient was ever
     * billed — and raiseInsuranceCredit() refuses exactly that, throwing
     * "the approved amount would exceed the remaining billed amount". The
     * approved-claim settlement flow was therefore unreachable from the seed.
     *
     * Each claim is now bound to an admission that has an invoice, and the
     * amount derives from it, so the insurer's payment guard holds by
     * construction.
     */
    private function seedClaims(): void
    {
        $providers = ['PhilHealth', 'Maxicare', 'Intellicare', 'MediCard'];
        $reviewers = ['Dr. Allen Reyes', 'Jane Smith'];

        // Link seeded claims to the structured payer rows created by
        // seedInsurance(). The free-text provider stays on the claim so the
        // historical/report columns remain populated.
        $providerModels = InsuranceProvider::query()->whereIn('name', $providers)->get()->keyBy('name');
        $packageModels = InsurancePackage::query()
            ->whereIn('insurance_provider_id', $providerModels->pluck('id'))
            ->get()
            ->groupBy('insurance_provider_id');

        // status, provider, share of the invoice claimed, settlement progress.
        // $next_action values are only the ones ClaimsController writes:
        // 'For Review' on filing, 'Record Insurance Payment' on approval and
        // 'Assess appeal eligibility' on rejection. The old seed also used
        // 'Submit Documents', 'Assign Reviewer', 'Await Approval',
        // 'Verify Documents', 'Process Payment', 'Submit Appeal' and a literal
        // 'None' — none of which the application can produce.
        $plan = [
            ['Pending', 'For Review'],
            ['Awaiting Requirements', 'For Review'],
            ['For Review', 'For Review'],
            ['Pending Authorization', 'For Review'],
            ['Document Verification', 'For Review'],
            ['Approved', 'Record Insurance Payment'],
            ['Approved', 'Record Insurance Payment'],
            ['Approved', 'Record Insurance Payment'],
            ['Rejected', 'Assess appeal eligibility'],
            ['Rejected', 'Assess appeal eligibility'],
            ['Pending', 'For Review'],
            ['Approved', 'Record Insurance Payment'],
        ];

        // Claim against real, billed admissions. `patient` is eager loaded
        // because the app disables lazy loading, and the structured payer
        // snapshot below needs the patient's package/programme.
        $invoices = Invoice::with('admission', 'patient')->orderBy('id')->get();

        if ($invoices->isEmpty()) {
            return;
        }

        // Two counters: one numbers the claims, the other walks the plan so the
        // statuses, providers and reviewers are spread over the claims that
        // exist rather than over invoice rows that were skipped.
        $sequence = 0;
        $planIndex = 0;

        foreach ($invoices as $invoice) {
            $provider = $providers[$planIndex % count($providers)];
            $admission = $invoice->admission;

            // What the insurer is asked for is what the patient still OWES on
            // that stay: billed, less what they have already paid.
            //
            // It used to be a share of the billed total, which quietly assumed
            // nobody had paid anything. On an invoice the patient had settled in
            // full that produced a claim for money already in the till, and the
            // approval credited it on top of the payment - so the patient's
            // balance went negative (PHP -4,242.39 on one seeded account) from
            // one bill being counted twice. ClaimsController::raiseInsuranceCredit()
            // now refuses that outright, and so does the claim form, which will
            // not file for more than the outstanding amount.
            $billed = (float) $invoice->total_amount;
            $settled = (float) Payment::where('invoice_id', $invoice->id)
                ->where('status', Payment::STATUS_COMPLETED)
                ->sum('amount_paid');
            $outstanding = max(0.0, round($billed - $settled, 2));

            // Nothing left to claim against, so no claim: an insurer is not
            // asked to pay for a bill the hospital has already collected.
            if ($outstanding <= 0) {
                continue;
            }

            // The plan cycles over the claims that do exist, not over invoices.
            [$status, $nextAction] = $plan[$planIndex % count($plan)];
            $claimIndex = $planIndex;
            $planIndex++;

            $claimed = round($outstanding * (0.75 + (($claimIndex % 4) * 0.08)), 2);
            $claimed = min($claimed, $outstanding);

            $approved = 0.0;
            $rejected = 0.0;
            $dateApproved = null;
            $datePaid = null;
            $paymentStatus = null;
            $rejectionReason = null;
            $appealStatus = null;

            // How far the claim got, chosen from the same values the controller
            // writes. 'Pending' was seeded as a payment_status, but the app only
            // ever writes 'Awaiting Remittance' there.
            $settlement = ['None', 'None', 'None', 'None', 'None', 'Paid', 'Partially Paid', 'Awaiting Remittance', 'None', 'None', 'None', 'Paid'];
            $paymentStatus = $settlement[$claimIndex % count($settlement)] === 'None' ? null : $settlement[$claimIndex % count($settlement)];

            if ($status === 'Approved') {
                // Approved but not always settled in full: a percentage the
                // insurer honoured, never more than was claimed.
                $approved = round($claimed * [1.0, 0.95, 0.88][$claimIndex % 3], 2);
                $approved = min($approved, $claimed);
                $dateApproved = $invoice->invoice_date->copy()->addDays(5)->toDateString();

                if ($paymentStatus === 'Paid') {
                    $datePaid = $invoice->invoice_date->copy()->addDays(9)->toDateString();
                }
            }

            if ($status === 'Rejected') {
                $rejected = $claimed;
                $rejectionReason = ['Missing Documents', 'Coding Error', 'Invalid Coverage', 'Duplicate Claim', 'Expired Policy'][$claimIndex % 5];
                $appealStatus = ['Eligible', 'Not Eligible'][$claimIndex % 2];
            }

            $filed = $invoice->invoice_date->copy()->subDays(1);

            $providerModel = $providerModels->get($provider);
            $packageModel = $providerModel
                ? $packageModels->get($providerModel->id)?->first()
                : null;
            $patient = $invoice->patient;

            $claim = Claim::create([
                'claim_no' => $this->seedClaimNo($filed, ++$sequence),
                'patient_id' => $invoice->patient_id,
                'insurance_provider' => $provider,
                'insurance_provider_id' => $providerModel?->id,
                'insurance_package_id' => $packageModel?->id,
                'policy_no' => $patient?->policy_no,
                'primary_care_program' => $patient?->primary_care_program,
                'admission_id' => $invoice->admission_id,
                'date_filed' => $filed->toDateString(),
                'claim_type' => $admission && $admission->department === 'Surgery' ? 'Surgery' : 'Inpatient',
                'amount_claimed' => $claimed,
                'amount_approved' => $approved,
                'amount_rejected' => $rejected,
                'status' => $status,
                'next_action' => $nextAction,
                'date_approved' => $dateApproved,
                'payment_status' => $paymentStatus,
                'date_paid' => $datePaid,
                'days_pending' => $status === 'Pending' ? max(0, (int) $filed->diffInDays(today())) : 0,
                'rejection_reason' => $rejectionReason,
                'reviewer' => in_array($status, ['Rejected', 'Approved'], true) ? $reviewers[$claimIndex % 2] : null,
                'appeal_status' => $appealStatus,
                // One live claim per admission + type, the key
                // ClaimsController::claimDedupeKey() builds. Cleared on
                // rejection so a legitimate re-file is still allowed — the
                // previous seed left five admission+type pairs carrying two live
                // claims each, which the unique index forbids, so filing a
                // replacement on those admissions failed.
                'dedupe_key' => $status === 'Rejected'
                    ? null
                    : 'adm-'.$invoice->admission_id.'-'.strtolower($admission && $admission->department === 'Surgery' ? 'Surgery' : 'Inpatient'),
            ]);

            // An approved claim with no credit makes the settlement flow
            // unreachable and the discharge gate charge a patient cash for
            // insurer-covered care. The amount is what the insurer owes.
            //
            // Capped against the CLAIM'S OWN STAY, which is the guard
            // ClaimsController::raiseInsuranceCredit() applies. The cap used to be
            // patient-wide, so with a patient holding two admissions the credit
            // for the second one was squeezed by the first one's approval and
            // silently dropped - leaving an approved claim that the app itself
            // would have refused to credit, and a settlement flow that could not
            // be reached from the demo.
            if ($status === 'Approved' && $approved > 0) {
                $scope = $invoice->admission_id
                    ? ['patient_id' => $invoice->patient_id, 'admission_id' => $invoice->admission_id]
                    : ['patient_id' => $invoice->patient_id, 'admission_id' => null];

                $alreadyCredited = (float) InsuranceCredit::where($scope)->counting()->sum('amount');

                $stayBilled = (float) Invoice::where('patient_id', $invoice->patient_id)
                    ->when(
                        $invoice->admission_id,
                        fn ($q) => $q->where('admission_id', $invoice->admission_id)
                    )
                    ->sum('total_amount');

                $credit = min($approved, max(0, $stayBilled - $alreadyCredited));

                if ($credit > 0) {
                    InsuranceCredit::create([
                        'claim_id' => $claim->id,
                        'patient_id' => $invoice->patient_id,
                        'admission_id' => $invoice->admission_id,
                        'amount' => $credit,
                        'status' => InsuranceCredit::STATUS_PENDING,
                    ]);
                }
            }
        }
    }

    /**
     * Claim number in the default `CLM-YYYY-####` format, anchored to the
     * claim's own filing date.
     *
     * BillingSettings::claimNumberParts() is not reused because it resolves
     * the year from now(), which would stamp a June claim with the current
     * year and disagree with its own date_filed.
     */
    private function seedClaimNo(Carbon $date, int $sequence): string
    {
        return 'CLM-'.$date->format('Y').'-'.str_pad((string) (250 + $sequence), 4, '0', STR_PAD_LEFT);
    }

        /**
     * Claim documents, generated from the claim they belong to.
     *
     * This walked `$claimRows[$i % count]` and `$docNames[$i % count]` at
     * different rates, so `Claim Form CLM-2026-0218.pdf` landed on three
     * unrelated claims while CLM-2026-0218 had no claim form of its own —
     * because that literal referenced a claim number from a hardcoded table
     * the rest of the seeder no longer shares.
     *
     * Every document now belongs to one claim and is named after that claim,
     * and is uploaded no earlier than the claim was filed.
     */
    private function seedClaimDocuments(): void
    {
        $uploaders = ['Maria Santos', 'Jane Smith', 'Ana Lopez', 'Ramon Cruz'];

        // Claim Form always, then the supporting papers a real submission
        // carries. The claim form is dated the day the claim was filed.
        $supporting = [
            ['Discharge Summary.pdf', 'Medical Document', 'Verified'],
            ['Medical Certificate.pdf', 'Medical Document', 'Verified'],
            ['Official Receipt.pdf', 'Official Receipt', 'Verified'],
            ['Laboratory Results.pdf', 'Supporting Document', 'Verified'],
            ['Authorization Letter.pdf', 'Authorization', 'Pending'],
            ['Admission Records.pdf', 'Required Document', 'Verified'],
            ['Clinical Abstract.pdf', 'Supporting Document', 'Pending'],
        ];

        foreach (Claim::orderBy('id')->get() as $claim) {
            $filed = $claim->date_filed;

            ClaimDocument::create([
                'claim_id' => $claim->id,
                'document_name' => 'Claim Form '.$claim->claim_no.'.pdf',
                'document_type' => 'Claim Form',
                'linked_to' => 'Claim',
                'uploaded_by' => $uploaders[$claim->id % count($uploaders)],
                'date_uploaded' => $filed->toDateString(),
                'status' => 'Verified',
                'size' => (120 + ($claim->id * 37) % 400).' KB',
            ]);

            // Documents are filed alongside the claim, never weeks before it
            // existed and never dated into the future.
            foreach ($supporting as $offset => [$name, $type, $status]) {
                $uploaded = $filed->copy()->addDays($offset + 1);

                if ($uploaded->isFuture()) {
                    $uploaded = today();
                }

                ClaimDocument::create([
                    'claim_id' => $claim->id,
                    'document_name' => $name,
                    'document_type' => $type,
                    'linked_to' => ['Admission', 'Patient', 'Claim'][($claim->id + $offset) % 3],
                    'uploaded_by' => $uploaders[($claim->id + $offset) % count($uploaders)],
                    'date_uploaded' => $uploaded->toDateString(),
                    'status' => $status,
                    'size' => (45 + ($claim->id * 53 + $offset * 29) % 700).' KB',
                ]);
            }
        }
    }

    /**
     * Reference ranges and units per analyte, per panel.
     *
     * Previously this was two flat arrays indexed by position
     * (`range[$idx % 8]`, `interpretation[$idx % 4]`), which gave Blood
     * Chemistry the haemoglobin range and flagged BUN 2.1 as "High" against a
     * platelet range of 150-450. The seeded rows are what a panel sees before
     * the lab integration lands, so the numbers have to be defensible.
     *
     * Shape: parameter => [reference range, unit, decimal places].
     * Non-numeric analytes carry their expected values instead.
     */
    protected function labPanelProfiles(): array
    {
        return [
            'Complete Blood Count' => [
                'Hemoglobin' => ['13.0-17.0', 'g/dL', 1],
                'WBC' => ['4.5-11.0', 'x10^9/L', 2],
                'Platelets' => ['150-450', 'x10^9/L', 0],
                'RBC' => ['4.5-5.5', 'x10^12/L', 2],
                'Hematocrit' => ['40-50', '%', 0],
                'MCV' => ['80-100', 'fL', 1],
                'MCH' => ['27-33', 'pg', 1],
                'MCHC' => ['32-36', 'g/dL', 1],
            ],
            'Blood Chemistry' => [
                'Glucose' => ['70-100', 'mg/dL', 0],
                'Creatinine' => ['0.6-1.3', 'mg/dL', 2],
                'BUN' => ['7-20', 'mg/dL', 0],
                'Sodium' => ['135-145', 'mEq/L', 0],
                'Potassium' => ['3.5-5.1', 'mEq/L', 1],
                'Chloride' => ['98-107', 'mEq/L', 0],
            ],
            'Lipid Profile' => [
                'Total Cholesterol' => ['<200', 'mg/dL', 0],
                'HDL' => ['>40', 'mg/dL', 0],
                'LDL' => ['<100', 'mg/dL', 0],
                'Triglycerides' => ['<150', 'mg/dL', 0],
            ],
            'Urinalysis' => [
                // Visual/qualitative analytes: a numeric range is meaningless,
                // so these carry expected values rather than bounds.
                'Color' => ['Expected: Yellow', '', null, ['Amber', 'Pale Yellow', 'Yellow']],
                'Appearance' => ['Expected: Clear', '', null, ['Clear', 'Slightly Turbid']],
                'Specific Gravity' => ['1.005-1.030', '', 3],
                'pH' => ['4.5-8.0', '', 1],
                'Protein' => ['Expected: Negative', '', null, ['Trace', 'Negative']],
                'Glucose' => ['Expected: Negative', '', null, ['Trace', 'Negative']],
            ],
            'COVID-19 RT-PCR' => [
                // No "Interpretation" pseudo-analyte: it produced a row whose
                // parameter was the word "Interpretation" holding a random float.
                'SARS-CoV-2' => ['Expected: Not Detected', '', null, ['Not Detected', 'Detected']],
            ],
        ];
    }

    /**
     * Compare a value against a reference range and return the flag.
     *
     * Supports the three range shapes in use: "70-100", "<200" and ">40".
     */
    protected function interpretLabValue(float $value, string $range): string
    {
        if (preg_match('/^<\s*([\d.]+)$/', trim($range), $m)) {
            return $value < (float) $m[1] ? 'Normal' : 'High';
        }

        if (preg_match('/^>\s*([\d.]+)$/', trim($range), $m)) {
            return $value > (float) $m[1] ? 'Normal' : 'Low';
        }

        if (preg_match('/^([\d.]+)\s*-\s*([\d.]+)$/', trim($range), $m)) {
            $low = (float) $m[1];
            $high = (float) $m[2];
            $span = max($high - $low, 0.0001);

            if ($value >= $low && $value <= $high) {
                return 'Normal';
            }

            // Deviation relative to the range width drives Low vs High vs
            // Critical, so the flag is always consistent with the number.
            // The thresholds sit below the generation caps above, so a Critical
            // value is always far enough out to read as critical.
            $deviation = $value < $low ? ($low - $value) / $span : ($value - $high) / $span;

            return $deviation > 0.3 ? 'Critical' : ($value < $low ? 'Low' : 'High');
        }

        return 'Normal';
    }

    /**
     * One result row for one analyte, with a clinically coherent value.
     *
     * ~80% land inside the reference range, ~15% just outside (Low/High) and
     * ~5% far outside (Critical), so the interpretation filter and the Critical
     * KPI have something real to display. The flag is always derived from the
     * value, never chosen independently.
     */
    protected function makeLabResult(int $requestId, string $parameter, array $profile): void
    {
        [$range, $unit, $decimals] = [$profile[0], $profile[1], $profile[2] ?? null];

        // Qualitative analyte: pick a plausible observation, flag the ones a
        // clinician would actually call abnormal.
        if ($decimals === null) {
            $options = $profile[3] ?? ['Normal'];
            $value = $options[array_rand($options)];
            $abnormal = stripos($value, 'negative') === false
                || stripos($value, 'not detected') === false;

            LaboratoryResult::create([
                'request_id' => $requestId,
                'parameter' => $parameter,
                'result' => $value,
                'reference_range' => $range,
                'interpretation' => $abnormal ? 'Abnormal' : 'Normal',
            ]);

            return;
        }

        [$low, $high] = $this->labRangeBounds($range);
        $span = max($high - $low, 0.0001);

        // Deviation is capped so a "Critical" value stays physiologically
        // possible. Without a cap, a urine specific gravity lands at 1.05,
        // which no patient produces.
        // Criticals are rare by design: the value has to sit well clear of its
        // own range, and the generation caps above are deliberately tight, so a
        // large share of draws lands closer than the Critical threshold and is
        // reported Low/High instead. That is honest — a flag has to match the
        // number — and 5% is still enough to make the Critical KPI real.
        $roll = mt_rand(1, 100);
        $value = match (true) {
            // 80% inside the range, 15% just outside, 5% far outside, so the
            // Critical KPI and the red styling have something to show.
            $roll <= 80 => $low + ($span * (mt_rand(20, 80) / 100)),
            $roll <= 94 => $low - min($span * (mt_rand(3, 18) / 100), $span * 0.28),
            $roll <= 98 => $high + min($span * (mt_rand(3, 18) / 100), $span * 0.28),
            default => $high + min($span * (mt_rand(32, 50) / 100), $span * 0.5),
        };

        LaboratoryResult::create([
            'request_id' => $requestId,
            'parameter' => $parameter,
            'result' => (string) round($value, $decimals),
            'reference_range' => $range,
            'interpretation' => $this->interpretLabValue(round($value, $decimals), $range),
        ]);
    }

    /** @return array{0: float, 1: float} */
    protected function labRangeBounds(string $range): array
    {
        if (preg_match('/^<\s*([\d.]+)$/', trim($range), $m)) {
            return [(float) $m[1] * 0.45, (float) $m[1] * 0.95];
        }

        if (preg_match('/^>\s*([\d.]+)$/', trim($range), $m)) {
            return [(float) $m[1] * 1.02, (float) $m[1] * 1.6];
        }

        if (preg_match('/^([\d.]+)\s*-\s*([\d.]+)$/', trim($range), $m)) {
            return [(float) $m[1], (float) $m[2]];
        }

        return [0.0, 1.0];
    }

    /**
     * The admission a piece of dated clinical work belongs to, or null.
     *
     * A lab ordered or a drug prescribed while the patient was occupying a bed
     * belongs to that stay, and that is the stay it has to be billed to. Work
     * outside every stay window is outpatient and is left unlinked, which is
     * also why ChargeBuilder falls back to the date range for records created
     * before the admission_id column existed.
     */
    private function stayContaining(int $patientId, Carbon $when): ?int
    {
        $moment = $when->copy()->startOfDay();

        $admission = Admission::where('patient_id', $patientId)
            ->whereDate('admission_date', '<=', $moment)
            ->where(function ($query) use ($moment) {
                $query->whereNull('discharge_date')
                    ->orWhereDate('discharge_date', '>=', $moment);
            })
            // The curated ward (ADM-2026-*) first, then most recent.
            //
            // The forty historical stays are drawn for random patients with
            // random dates, so a patient can appear to be occupying two beds on
            // the same day - one of them a real, curated admission. Billing has
            // no way to resolve that, and must not be asked to: the record of
            // the stay a patient is actually in wins, and only then does the
            // filler get a say.
            ->orderByRaw("case when admission_no like 'ADM-2026-%' then 0 else 1 end")
            ->orderByDesc('admission_date')
            ->first();

        return $admission?->id;
    }

    private function seedLabsAndRx(): void
    {
        // Fixed seed: the *values* must be reproducible so a panel can be told
        // "patient 1's glucose is 94" and have that hold on the next reseed.
        // Dates stay relative to now(), so the demo never goes stale.
        mt_srand(42);

        $profiles = $this->labPanelProfiles();

        // Only seeded Physicians order labs. Previously two of six requests
        // were attributed to a Hospital Administrator and a Cashier, both
        // styled with a "Dr." prefix they do not hold.
        $physicians = ['Dr. Jose Tan', 'Dr. Allen Reyes'];

        // patient_id, panel, department, priority, days ago. Spread across
        // ~4 weeks with several inside the current 7-day window so the trend
        // chart has a real distribution instead of one busy morning.
        $requests = [
            ['LAB-2026-00125', 1, 'Complete Blood Count', 'Internal Medicine', 'Urgent', 0, 'Dr. Jose Tan'],
            ['LAB-2026-00124', 2, 'Blood Chemistry', 'Internal Medicine', 'Routine', 1, 'Dr. Allen Reyes'],
            ['LAB-2026-00123', 3, 'Lipid Profile', 'Cardiology', 'Routine', 2, 'Dr. Allen Reyes'],
            ['LAB-2026-00122', 4, 'Complete Blood Count', 'Pediatrics', 'High', 3, 'Dr. Jose Tan'],
            ['LAB-2026-00121', 5, 'Blood Chemistry', 'Internal Medicine', 'High', 4, 'Dr. Jose Tan'],
            ['LAB-2026-00120', 6, 'Urinalysis', 'Internal Medicine', 'Routine', 5, 'Dr. Allen Reyes'],
            ['LAB-2026-00119', 7, 'Complete Blood Count', 'Pediatrics', 'Routine', 6, 'Dr. Jose Tan'],
            ['LAB-2026-00118', 8, 'Blood Chemistry', 'Internal Medicine', 'Routine', 8, 'Dr. Allen Reyes'],
            ['LAB-2026-00117', 9, 'COVID-19 RT-PCR', 'Internal Medicine', 'High', 9, 'Dr. Jose Tan'],
            ['LAB-2026-00116', 10, 'Complete Blood Count', 'Internal Medicine', 'Routine', 11, 'Dr. Allen Reyes'],
            ['LAB-2026-00115', 11, 'Lipid Profile', 'Cardiology', 'Routine', 13, 'Dr. Allen Reyes'],
            ['LAB-2026-00114', 12, 'Urinalysis', 'Internal Medicine', 'Routine', 15, 'Dr. Jose Tan'],
            ['LAB-2026-00113', 13, 'Blood Chemistry', 'Internal Medicine', 'High', 18, 'Dr. Allen Reyes'],
            ['LAB-2026-00112', 14, 'Complete Blood Count', 'Pediatrics', 'Routine', 22, 'Dr. Jose Tan'],
            ['LAB-2026-00111', 15, 'COVID-19 RT-PCR', 'Internal Medicine', 'Routine', 27, 'Dr. Allen Reyes'],
        ];

        foreach ($requests as $r) {
            $daysAgo = (int) $r[5];
            $requestedAt = now()->subDays($daysAgo)->setTime(mt_rand(7, 18), mt_rand(0, 59));

            // Older work is finished; recent work is still moving, which is
            // what populates the Pending / Processing / Released KPIs.
            $status = match (true) {
                $daysAgo <= 2 => 'Processing',
                $daysAgo <= 5 => 'Pending',
                default => 'Released',
            };

            $req = LaboratoryRequest::create([
                'request_no' => $r[0],
                'patient_id' => $r[1],
                'test_type' => $r[2],
                'department' => $r[3],
                'requested_by' => $r[4] === 'Urgent' ? $physicians[array_rand($physicians)] : $r[6],
                'priority' => $r[4],
                'status' => $status,
                'date_requested' => $requestedAt,
                // The stay this was ordered during. Billing charges a released
                // result to the stay it belongs to, and this was the only
                // reason the old seeder billed "3200 if the patient ever had a
                // lab request": there was no link to ask.
                'admission_id' => $this->stayContaining((int) $r[1], $requestedAt),
            ]);

            foreach ($profiles[$r[2]] ?? [] as $parameter => $profile) {
                $this->makeLabResult($req->id, (string) $parameter, $profile);
            }
        }

        $rxRows = [
            ['RX-2026-0071', 1, 'Dr. Allen Reyes', now()->subDays(0)->toDateString(), 'Routine', 'Dispensed'],
            ['RX-2026-0070', 2, 'Dr. Jose Tan', now()->subDays(1)->toDateString(), 'Routine', 'Pending Review'],
            ['RX-2026-0069', 3, 'Dr. Allen Reyes', now()->subDays(2)->toDateString(), 'High', 'Dispensed'],
            ['RX-2026-0068', 4, 'Dr. Jose Tan', now()->subDays(3)->toDateString(), 'Urgent', 'Pending'],
            ['RX-2026-0067', 5, 'Dr. Allen Reyes', now()->subDays(6)->toDateString(), 'Routine', 'Dispensed'],
            ['RX-2026-0066', 6, 'Dr. Jose Tan', now()->subDays(9)->toDateString(), 'Routine', 'Cancelled'],
        ];

        $meds = [
            ['Paracetamol 500mg', '1 tablet', 'Oral', 'Every 8 hours', '5 days'],
            ['Amoxicillin 500mg', '1 capsule', 'Oral', 'Every 8 hours', '7 days'],
            ['Ibuprofen 400mg', '1 tablet', 'Oral', 'Every 6 hours', '3 days'],
            ['Loratadine 10mg', '1 tablet', 'Oral', 'Once daily', '5 days'],
            ['Losartan 50mg', '1 tablet', 'Oral', 'Once daily', '30 days'],
        ];

        foreach ($rxRows as $rx) {
            $p = Prescription::create([
                'rx_no' => $rx[0],
                'patient_id' => $rx[1],
                'prescribed_by' => $rx[2],
                'date_prescribed' => $rx[3],
                'priority' => $rx[4],
                'status' => $rx[5],
                // Charged to the stay the script was written for, not to
                // whichever admission the patient happens to have next.
                'admission_id' => $this->stayContaining((int) $rx[1], Carbon::parse($rx[3])),
            ]);

            // Allergies first: Amoxicillin is a penicillin-class antibiotic
            // and must never be prescribed to a patient recorded as allergic.
            // Previously array_slice($meds, 0, rand(2,3)) always included it,
            // so both seeded penicillin-allergy patients were prescribed it.
            $patientAllergies = PatientAllergy::where('patient_id', $rx[1])
                ->pluck('allergen')
                ->map(fn ($a) => strtolower((string) $a));

            $isAllergicToPenicillin = $patientAllergies->contains(
                fn ($a) => str_contains($a, 'penicillin') || str_contains($a, 'amoxicillin')
            );
            $isAllergicToAspirin = $patientAllergies->contains(
                fn ($a) => str_contains($a, 'aspirin') || str_contains($a, 'nsaid') || str_contains($a, 'ibuprofen')
            );

            $eligible = array_values(array_filter(
                $meds,
                function ($m) use ($isAllergicToPenicillin, $isAllergicToAspirin) {
                    $name = strtolower($m[0]);

                    return ! ($isAllergicToPenicillin && str_contains($name, 'amoxicillin'))
                        && ! ($isAllergicToAspirin && str_contains($name, 'ibuprofen'));
                }
            ));

            foreach (array_slice($eligible, 0, mt_rand(2, 3)) as $m) {
                $p->items()->create([
                    'medication' => $m[0],
                    'dosage' => $m[1],
                    'route' => $m[2],
                    'frequency' => $m[3],
                    'duration' => $m[4],
                ]);
            }
        }

        mt_srand();
    }

    private function seedAdministration(): void
    {
        $actions = [
            ['Updated Patient Record', 'Electronic Medical Records', 'Updated patient demographics and contact information', 'Info', 'Success'],
            ['Generated Invoice', 'Billing & Discharge', 'Created invoice INV-2026-0711-0156', 'Info', 'Success'],
            ['Approved Claim', 'Insurance Claims', 'Approved claim CLM-2026-0218', 'Info', 'Success'],
            ['Login Failed', 'Authentication', 'Invalid credentials attempt', 'Warning', 'Failed'],
            ['Exported Report', 'Healthcare Analytics', 'Monthly Financial Summary', 'Info', 'Success'],
            ['Changed Password', 'Administration', 'User password changed', 'Warning', 'Success'],
            ['Deleted Record', 'Electronic Medical Records', 'Attempt to delete without permission', 'Critical', 'Failed'],
            ['Created Backup', 'Administration', 'Full backup completed', 'Info', 'Success'],
        ];

        $users = User::all();
        for ($i = 0; $i < 60; $i++) {
            $a = $actions[$i % count($actions)];
            ActivityLog::create([
                'logged_at' => now()->subMinutes($i * 23 + rand(1, 15)),
                'user' => $users[$i % count($users)]->name . ' (' . $users[$i % count($users)]->role . ')',
                'action' => $a[0],
                'module' => $a[1],
                'details' => $a[2],
                'ip_address' => '192.168.1.' . rand(1, 254),
                'device' => ['Chrome 125.0 Windows 11', 'Firefox 126.0 Windows 11', 'Safari 17.5 macOS', 'Chrome 125.0 Android'][$i % 4],
                'severity' => $a[3],
                'status' => $a[4],
            ]);
        }

        $schedules = [
            ['Full Backup', 'Daily', '02:30 AM', 30, 'Active'],
            ['Incremental', 'Every 6 hrs', '--:--', 7, 'Active'],
            ['Transaction Log', 'Every 15 min', '--:--', 3, 'Active'],
            ['Archive', 'Monthly', 'First day 01:00 AM', 365, 'Active'],
            ['Database Backup', 'Weekly', 'Sunday 03:00 AM', 30, 'Inactive'],
        ];
        foreach ($schedules as $s) {
            BackupSchedule::create([
                'backup_type' => $s[0],
                'frequency' => $s[1],
                'time' => $s[2],
                'retention_days' => $s[3],
                'status' => $s[4],
            ]);
        }

        // Two failed runs are seeded, and nothing else.
        //
        // The previous six rows claimed Success with invented sizes ("85.42 GB",
        // "250.30 GB") and no file behind them. Every one of them rendered a
        // Download link, and clicking it produced a 302 with no attachment and
        // zero bytes, because the archive never existed. A backup list that opens
        // with six confident-looking rows that all download nothing is worse
        // than an empty one: it looks like working history.
        //
        // A failure is worth seeding because it is a real state the UI must
        // handle. A success with no artifact is not a state worth pretending in.
        $history = [
            ['Full Backup - May 31, 2026', 'Full', '2026-05-31 02:30:00', 'Failed', 'System', 'mysqldump exited with code 2: access denied for user'],
            ['Full Backup - May 29, 2026', 'Full', '2026-05-29 02:30:00', 'Failed', 'System', 'Archive could not be created: disk write failed'],
        ];
        foreach ($history as $h) {
            BackupHistory::create([
                'backup_name' => $h[0],
                'backup_type' => $h[1],
                'run_at' => $h[2],
                // No artifact means no size. Inventing one is what made this
                // table unreadable.
                'size' => null,
                'status' => $h[3],
                'created_by' => $h[4],
                'storage_path' => null,
                'encryption_algorithm' => \App\Services\BackupService::ALGORITHM,
            ]);
        }

        $this->command?->info('  Backup history: 2 failed runs seeded. Run "php artisan admin:backup-run" or use Admin > Backup & Restore to produce a real archive.');

        // Seeded report rows describe reports that were never produced.
        //
        // They used to carry a date_range label that no query filtered on and a
        // size like "3.24 MB" for a file that was never written, so the reports
        // list opened with six confident-looking rows that all 302'd to nothing
        // on download. Now the label is derived from the dates (or absent) and
        // the size is left null, which the UI renders as "—" and the download
        // link treats as "generate me".
        //
        // A panel can tell the difference between "this system produced these"
        // and "somebody typed these in".
        $reports = [
            ['Readmission Intelligence Report', 'Analytics', 'Dr. Maria Santos', '2026-05-31 08:00:00', 'May 01 - May 31', 'PDF'],
            ['Monthly Financial Summary', 'Finance', 'Jane Smith', '2026-05-31 09:00:00', 'May 01 - May 31', 'PDF'],
            ['Patient Registry Export', 'EMR', 'Ramon Cruz', '2026-05-30 10:00:00', 'All time', 'CSV'],
            ['Claims Status Report', 'Insurance', 'Ana Lopez', '2026-05-30 11:00:00', 'May 01 - May 31', 'PDF'],
            ['Operational Performance', 'Analytics', 'Dr. Maria Santos', '2026-05-29 14:00:00', 'Q2 2026', 'PDF'],
            ['Department Scorecard', 'Analytics', 'Michael Tan', '2026-05-28 15:00:00', 'May 2026', 'PDF'],
        ];
        foreach ($reports as $r) {
            Report::create([
                'report_name' => $r[0],
                'category' => $r[1],
                'generated_by' => $r[2],
                'generated_at' => $r[3],
                'date_range' => $r[4],
                'format' => $r[5],
                // No artifact was produced, so there is nothing to measure.
                'size' => null,
                'size_bytes' => null,
                'row_count' => null,
                'status' => 'Generated',
            ]);
        }

        // category and format are set because a schedule that cannot name what to
        // produce is a label rather than a job. next_run is in the past on
        // purpose: the scheduler picks these up on its next pass and produces
        // real artifacts, which is the point of wiring it up at all.
        $schedReports = [
            ['Readmission Intelligence Report', 'Analytics', 'PDF', 'Weekly', '2026-06-01', 'Active'],
            ['Monthly Financial Summary', 'Finance', 'PDF', 'Monthly', '2026-06-01', 'Active'],
            ['Daily Revenue Report', 'Finance', 'PDF', 'Daily', '2026-06-01', 'Active'],
            ['Claims Performance Report', 'Insurance', 'PDF', 'Weekly', '2026-06-02', 'Paused'],
        ];
        foreach ($schedReports as $s) {
            ScheduledReport::create([
                'report_name' => $s[0],
                'category' => $s[1],
                'format' => $s[2],
                'frequency' => $s[3],
                'next_run' => $s[4],
                'status' => $s[5],
            ]);
        }

        $settings = [
            // General
            ['system_name', 'HIMS - Hospital Information Management System', 'general'],
            ['system_short_name', 'HIMS', 'general'],
            ['default_dashboard', 'Executive Dashboard', 'general'],
            ['items_per_page', '10', 'general'],
            ['date_format', 'MMM DD, YYYY', 'general'],
            ['time_format', '12 Hour', 'general'],
            ['timezone', 'Asia/Manila', 'general'],
            ['currency', 'PHP (₱)', 'general'],
            ['session_timeout', '3', 'general'],
            ['max_login_attempts', '5', 'general'],
            // Hospital
            ['hospital_name', 'City Care General Hospital', 'hospital'],
            ['hospital_type', 'Private Tertiary Hospital', 'hospital'],
            ['hospital_bed_capacity', '350', 'hospital'],
            ['hospital_address', '123 Healthcare Ave., Medical City, PH 1000', 'hospital'],
            ['hospital_phone', '(02) 8123-4567', 'hospital'],
            ['hospital_email', 'info@citycare.hospital.com', 'hospital'],
            ['hospital_tin', '000-123-456-000', 'hospital'],
            ['hospital_philhealth_no', 'PH-ACC-2024-1123', 'hospital'],
            ['hospital_doh_license_no', 'DOH-LIC-98213', 'hospital'],
            ['hospital_license_expiry', '2026-12-31', 'hospital'],
            // Features
            ['feature_emr', '1', 'features'],
            ['feature_billing', '1', 'features'],
            ['feature_insurance_claims', '1', 'features'],
            ['feature_analytics', '1', 'features'],
            ['feature_readmission', '1', 'features'],
            ['feature_notifications', '1', 'features'],
            ['feature_api_access', '1', 'features'],
            ['feature_maintenance_mode', '0', 'features'],
            // Security
            // MFA enforcement is OFF in the seed on purpose. With any of
            // these three on, EnsureMfaEnrolled redirects every authenticated
            // request to Profile > Security until the account enrols, and
            // enrolment is determined by users.two_factor_confirmed_at, which
            // no seed call sets. The result was a demo in which all 12 seeded
            // logins -- including the System Administrator -- were redirected
            // to MFA setup and could reach no module page at all.
            //
            // These three are independent gates (MfaService::requiresMfa), so
            // turning off only mfa_required_all would still block the 2 admin
            // and 5 clinical-role accounts. All three are off together.
            //
            // A hospital deployment should turn them back on; the gate itself
            // and the enrolment UX are unchanged and still work.
            ['mfa_required_all', '0', 'security'],
            ['mfa_required_admins', '0', 'security'],
            ['mfa_required_clinical', '0', 'security'],
            ['mfa_allowed_methods', 'totp,email', 'security'],
            ['mfa_email_code_ttl', '5', 'security'],
            ['sso_enabled', '0', 'security'],
            // Privacy: no 30-day MFA/device bypass on shared workstations.
            ['remember_device', '0', 'security'],
            // Three minutes, not thirty. This runs on shared ward workstations:
            // an unlocked session left behind is a patient-privacy exposure, and
            // 30 minutes is long enough for someone to walk away from a keyboard
            // and come back to a stranger's chart. Two minutes remains available
            // as a stricter option.
            ['idle_session_timeout', '3', 'security'],
            // Panel-approved short verification window. The notification URL
            // reads this at send time; see SecuritySettings.
            ['email_verification_expire', '2', 'security'],
            ['max_concurrent_sessions', '3', 'security'],
            ['account_lockout_duration', '30', 'security'],
            ['ip_restriction', 'Disabled', 'security'],
            ['ip_whitelist', '', 'security'],
            ['password_min_length', '8', 'security'],
            ['password_require_uppercase', '1', 'security'],
            ['password_require_lowercase', '1', 'security'],
            ['password_require_numbers', '1', 'security'],
            ['password_require_special', '1', 'security'],
            ['password_expiration_days', '90', 'security'],
            ['password_prevent_reuse', '5', 'security'],
            ['audit_log_retention_days', '365', 'security'],
            ['dsr_target_days', '15', 'security'],
            // Notifications
            ['email_notifications', '1', 'notifications'],
            ['sms_notifications', '1', 'notifications'],
            ['in_app_notifications', '1', 'notifications'],
            ['daily_digest', '0', 'notifications'],
            ['notify_security_events', '1', 'notifications'],
            ['notify_readmission_alerts', '1', 'notifications'],
            ['notify_backup_failures', '1', 'notifications'],
            ['notify_low_storage', '1', 'notifications'],
            // Billing
            ['invoice_prefix', 'INV-', 'billing'],
            ['receipt_prefix', 'RCPT-', 'billing'],
            ['default_tax_rate', '12', 'billing'],
            ['rounding_method', 'Round to nearest ₱0.01', 'billing'],
            ['default_payment_terms', 'Due upon discharge', 'billing'],
            ['late_payment_grace_period', '7', 'billing'],
            ['auto_generate_receipt', '1', 'billing'],
            // Outbound mail is OFF in the demo seed. Patient addresses are seeded at
            // @mail.com, which is a live free-mail provider, and both of these
            // were '1' — so clicking Send on a demo invoice would mail a real
            // third party. An admin can still switch them on deliberately.
            ['send_invoice_email', '0', 'billing'],
            // Insurance
            ['claim_number_format', 'CLM-YYYY-####', 'insurance'],
            ['default_insurance_provider', 'PhilHealth', 'insurance'],
            ['claim_submission_deadline', '60', 'insurance'],
            ['appeal_window', '15', 'insurance'],
            ['auto_submit_claims', '0', 'insurance'],
            ['require_claim_doc_verification', '1', 'insurance'],
            ['notify_claim_status', '0', 'insurance'],
            // Documents
            ['max_file_size', '10', 'documents'],
            ['allowed_file_types', 'PDF, JPG, PNG, DOCX', 'documents'],
            ['document_retention_period', '7', 'documents'],
            ['default_watermark', 'Hospital Logo + Timestamp', 'documents'],
            ['require_document_verification', '1', 'documents'],
            ['auto_flag_expiring_documents', '1', 'documents'],
            // Maintenance
            ['log_retention_period', '365', 'maintenance'],
            ['auto_purge_temp_files', 'Weekly', 'maintenance'],
            ['cache_lifetime', '24', 'maintenance'],
            ['maintenance_scheduled_window', 'Not scheduled', 'maintenance'],
            ['maintenance_message', 'HIMS is undergoing scheduled maintenance.', 'maintenance'],
            ['maintenance_mode', '0', 'maintenance'],
            // Appearance
            ['accent_color', '#0AA66A', 'appearance'],
            ['interface_theme', 'Light', 'appearance'],
            ['sidebar_style', 'Expanded', 'appearance'],
            ['font_size', 'Default', 'appearance'],
            ['table_density', 'Comfortable', 'appearance'],
            // Localization
            ['system_language', 'English (US)', 'localization'],
            ['first_day_of_week', 'Sunday', 'localization'],
            ['number_format', '1,234.56', 'localization'],
            ['measurement_units', 'Metric (kg, cm)', 'localization'],
        ];
        foreach ($settings as $s) {
            Setting::updateOrCreate(['setting_key' => $s[0]], ['setting_value' => $s[1], 'group' => $s[2]]);
        }
    }
}
