<?php

namespace Tests\Feature;

use App\Models\Claim;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/**
 * Role permission matrix enforcement: every role can only access what
 * User::PERMISSIONS allows — reads need Full|Read, writes need Full.
 *
 * Expectations are derived from the matrix itself, so any matrix change
 * automatically changes what this test enforces.
 */
class PermissionMatrixTest extends TestCase
{
    use RefreshDatabase;

    private const READ_ROUTES = [
        'emr' => 'emr.patient-registry',
        'billing' => 'billing.billing',
        'claims' => 'claims.dashboard',
        'analytics' => 'analytics.executive',
        'admin' => 'admin.users-roles',
    ];

    private function makeUser(string $role): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role, 'status' => 'Active'])->save();

        return $user->refresh();
    }

    private function makePatient(): Patient
    {
        return Patient::create([
            'patient_no' => 'P-MTX-'.uniqid(),
            'first_name' => 'Matrix',
            'last_name' => 'Probe',
            'birth_date' => '1990-01-01',
            'gender' => 'Male',
        ]);
    }

    /**
     * @return array<string, array{string, string, bool, bool}>
     */
    private function writeProbes(): array
    {
        $patient = $this->makePatient();
        $claim = Claim::create([
            'claim_no' => 'CLM-MTX-'.uniqid(),
            'patient_id' => $patient->id,
            'date_filed' => now()->toDateString(),
        ]);

        return [
            'emr' => ['post', route('emr.patients.store'), [
                'first_name' => 'New',
                'last_name' => 'Patient',
                'birth_date' => '1995-05-05',
                'gender' => 'Female',
                'status' => 'Outpatient',
            ]],
            'billing' => ['post', route('billing.invoices.store'), [
                'patient_id' => $patient->id,
                'department' => 'Cardiology',
                'invoice_date' => now()->toDateString(),
                'items' => [['description' => 'Service', 'amount' => 100.00]],
            ]],
            'claims' => ['post', route('claims.documents.store'), [
                'claim_id' => $claim->id,
                'document' => UploadedFile::fake()->create('doc.pdf', 100, 'application/pdf'),
            ]],
            'analytics' => ['post', route('analytics.reports.schedule.store'), [
                'report_name' => 'Weekly census',
                'frequency' => 'weekly',
            ]],
            'admin' => ['post', route('admin.users.store'), [
                'name' => 'Probe User',
                'email' => 'probe-'.uniqid().'@example.com',
                'emp_id' => 'EMP-MTX-'.uniqid(),
                'department' => 'Finance',
                'role' => 'Nurse',
                'password' => 'x',
            ]],
        ];
    }

    public function test_read_access_matches_matrix(): void
    {
        foreach (array_keys(User::PERMISSIONS) as $role) {
            $user = $this->makeUser($role);

            foreach (self::READ_ROUTES as $module => $route) {
                $allowed = User::PERMISSIONS[$role][$module] !== User::NONE;

                $response = $this->actingAs($user)->get(route($route));

                if ($allowed) {
                    $response->assertOk("Role {$role} should read {$module}");
                } else {
                    $response->assertForbidden("Role {$role} must not read {$module}");
                }
            }
        }
    }

    public function test_write_access_matches_matrix(): void
    {
        foreach (array_keys(User::PERMISSIONS) as $role) {
            $user = $this->makeUser($role);

            foreach ($this->writeProbes() as $module => [$method, $url, $payload]) {
                $canWrite = User::PERMISSIONS[$role][$module] === User::FULL;

                $response = $this->actingAs($user)->{$method}($url, $payload);

                if ($canWrite) {
                    // Full access: must not be rejected for authorization.
                    // (Validation may still fail — e.g. the probe admin
                    // password — which is fine and unrelated to permission.)
                    $this->assertNotEquals(403, $response->status(), "Role {$role} should write {$module}");
                } else {
                    $response->assertForbidden("Role {$role} must not write {$module}");
                }
            }
        }
    }

    public function test_billing_officer_cannot_create_patient_record(): void
    {
        // Exact reported bug: Billing Officer is emr=READ and must not add
        // medical records.
        $officer = $this->makeUser('Billing Officer');

        $response = $this->actingAs($officer)->post(route('emr.patients.store'), [
            'first_name' => 'Sneaky',
            'last_name' => 'Insert',
            'birth_date' => '1995-05-05',
            'gender' => 'Female',
            'status' => 'Outpatient',
        ]);

        $response->assertForbidden();
        $this->assertDatabaseMissing('patients', ['first_name' => 'Sneaky']);
    }

    public function test_physician_can_create_patient_record(): void
    {
        // Positive control: emr=FULL role still works after the guards.
        $physician = $this->makeUser('Physician');

        $response = $this->actingAs($physician)->post(route('emr.patients.store'), [
            'first_name' => 'Allowed',
            'last_name' => 'Insert',
            'birth_date' => '1995-05-05',
            'gender' => 'Female',
            'status' => 'Outpatient',
        ]);

        $response->assertSessionHasNoErrors();
        $this->assertDatabaseHas('patients', ['first_name' => 'Allowed']);
    }

    public function test_read_only_users_do_not_see_mutating_ui(): void
    {
        // UI reflects permissions: mutating buttons/forms are hidden from
        // read-only users instead of failing only after submit.
        $officer = $this->makeUser('Billing Officer'); // emr=READ, billing=FULL
        $nurse = $this->makeUser('Nurse'); // emr=FULL, billing=READ
        $mro = $this->makeUser('Medical Records Officer'); // claims=READ
        $analyst = $this->makeUser('Data Analyst'); // analytics=FULL

        $emrHtml = $this->actingAs($officer)->get(route('emr.patient-registry'))->assertOk()->getContent();
        $this->assertStringNotContainsString('Import Patients', $emrHtml);
        $this->assertStringNotContainsString('emr/patients', $emrHtml);

        $billingHtml = $this->actingAs($nurse)->get(route('billing.billing'))->assertOk()->getContent();

        // Generate Bill is the control that raises a receivable now, so this is
        // the one a read-only role must not see. "Create Invoice" was removed as a
        // second, chart-free entry point; asserting on it would pass for everyone
        // and guard nothing.
        $this->assertStringNotContainsString('Generate Bill', $billingHtml);
        $this->assertStringNotContainsString('Receive Payment', $billingHtml);

        $claimsHtml = $this->actingAs($mro)->get(route('claims.documents'))->assertOk()->getContent();
        $this->assertStringNotContainsString('Upload Document', $claimsHtml);

        $reportsHtml = $this->actingAs($officer)->get(route('analytics.reports'))->assertOk()->getContent();
        $this->assertStringNotContainsString('rpAddScheduleBtn', $reportsHtml);
        $this->assertStringNotContainsString('rpScheduleModal', $reportsHtml);
    }

    public function test_full_access_users_see_mutating_ui(): void
    {
        $physician = $this->makeUser('Physician'); // emr=FULL
        $officer = $this->makeUser('Billing Officer'); // billing=FULL
        $claimsOfficer = $this->makeUser('Claims Officer'); // claims=FULL
        $analyst = $this->makeUser('Data Analyst'); // analytics=FULL
        $admin = $this->makeUser('System Administrator'); // admin=FULL

        // Patients arrive by CSV import, so that is the mutating UI a full EMR
        // role is expected to find here. It used to assert "Register New Patient",
        // which is gone.
        $this->assertStringContainsString(
            'Import Patients',
            $this->actingAs($physician)->get(route('emr.patient-registry'))->assertOk()->getContent()
        );
        $this->assertStringContainsString(
            'Generate Bill',
            $this->actingAs($officer)->get(route('billing.billing'))->assertOk()->getContent()
        );

        // One way in only. The manual "Create Invoice" modal was removed because a
        // bill is derived from the patient's chart, and anything that cannot be
        // derived is a manual line on the draft (Invoice Detail > Adjust Lines).
        // A second entry point that raises a receivable with no chart basis is the
        // fabrication the derived workflow exists to prevent.
        $officerBillingHtml = $this->actingAs($officer)->get(route('billing.billing'))->assertOk()->getContent();
        $this->assertStringNotContainsString('createInvoiceModal', $officerBillingHtml);
        $this->assertStringNotContainsString('billing.invoices.store', $officerBillingHtml);
        $this->assertStringContainsString(
            'Upload Document',
            $this->actingAs($claimsOfficer)->get(route('claims.documents'))->assertOk()->getContent()
        );
        $this->assertStringContainsString(
            'rpAddScheduleBtn',
            $this->actingAs($analyst)->get(route('analytics.reports'))->assertOk()->getContent()
        );
        $this->assertStringContainsString(
            'Add User',
            $this->actingAs($admin)->get(route('admin.users-roles'))->assertOk()->getContent()
        );
    }

    /**
     * Patients enter by CSV import only.
     *
     * The per-patient "Register New Patient" dialog is gone, so there is no
     * second way to create a patient by typing one field at a time. The route
     * is deliberately retained: the seeder and several tests post to it, and it
     * is where a future registration feed would land. Removing the UI is not the
     * same as removing the endpoint, and this test says so.
     *
     * The interesting half is that this holds for the most privileged role too.
     * A button that only disappears for read-only users is a permission control;
     * one that disappears for everyone is a single-entry-point rule, and the two
     * need separate tests.
     */
    public function test_no_role_can_reach_the_manual_patient_registration_dialog(): void
    {
        foreach (['System Administrator', 'Physician', 'Nurse', 'Billing Officer', 'Data Analyst'] as $role) {
            $html = $this->actingAs($this->makeUser($role))
                ->get(route('emr.patient-registry'))
                ->assertOk()
                ->getContent();

            $this->assertStringNotContainsString('addPatientModal', $html, "{$role} can still reach the register dialog.");
            $this->assertStringNotContainsString('Register New Patient', $html, "{$role} still sees the register button.");
            $this->assertStringNotContainsString('emr.patients.store', $html, "{$role} still has a form posting to the store route.");

            // The label the sidebar now uses.
            $this->assertStringContainsString('Patient List', $html, "{$role} does not see the renamed list.");
        }
    }
}
