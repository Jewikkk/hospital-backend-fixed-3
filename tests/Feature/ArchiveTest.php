<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Invoice;
use App\Models\Patient;
use App\Models\ScheduledReport;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Archive (soft-delete) workflow regression guards:
 *
 * - Patients & invoices are archive-only (no force-delete route/method).
 * - Users & scheduled reports soft-delete; force-delete is System
 *   Administrator + own password + mandatory reason, already-archived only.
 * - Archiving a user revokes Sanctum tokens and DB session rows; the
 *   account cannot log in until restored.
 * - Read-only roles can open archive pages but get no action buttons.
 */
class ArchiveTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role, ?string $department = null): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role, 'status' => 'Active', 'department' => $department])->save();

        return $user->refresh();
    }

    private function makePatient(): Patient
    {
        return Patient::create([
            'patient_no' => 'P-ARC-'.uniqid(),
            'first_name' => 'Archive',
            'last_name' => 'Probe',
            'birth_date' => '1990-01-01',
            'gender' => 'Female',
        ]);
    }

    private function makeInvoice(Patient $patient, float $total = 1000.0, float $paid = 400.0): Invoice
    {
        return Invoice::create([
            'invoice_no' => 'INV-ARC-'.uniqid(),
            'patient_id' => $patient->id,
            'department' => 'Cardiology',
            'invoice_date' => now()->toDateString(),
            'total_amount' => $total,
            'paid_amount' => $paid,
            'status' => 'Unpaid',
        ]);
    }

    private function makeSchedule(string $status = 'Paused'): ScheduledReport
    {
        return ScheduledReport::create([
            'report_name' => 'Archive probe schedule',
            'frequency' => 'weekly',
            'next_run' => now()->addWeek()->toDateString(),
            'status' => $status,
        ]);
    }

    private function insertFakeSession(int $userId): string
    {
        $id = 'sess_arc_'.uniqid();
        DB::table('sessions')->insert([
            'id' => $id,
            'user_id' => $userId,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'ArchiveTest',
            'payload' => base64_encode('test'),
            'last_activity' => time(),
        ]);

        return $id;
    }

    public function test_archive_patient_hides_from_registry_and_shows_in_archive_center(): void
    {
        $physician = $this->makeUser('Physician');
        $admin = $this->makeUser('System Administrator');
        $patient = $this->makePatient();

        $this->actingAs($physician)
            ->post(route('emr.patients.archive', $patient), ['reason' => 'Duplicate test record'])
            ->assertSessionHasNoErrors();

        $this->assertSoftDeleted('patients', ['id' => $patient->id]);
        $this->assertDatabaseHas('archive_events', [
            'record_type' => 'patient',
            'record_id' => $patient->id,
            'action' => 'archive',
            'reason' => 'Duplicate test record',
        ]);

        $registry = $this->actingAs($physician)->get(route('emr.patient-registry'))->assertOk();
        $registry->assertSee('No patients found.');
        $registry->assertSee('Total Patients');
        $this->assertSame(
            0,
            Patient::count(),
            'Archived patient must be excluded from the active registry query.'
        );

        // Old per-module archive routes redirect to the Archive Center.
        $this->actingAs($physician)->get(route('emr.archive'))
            ->assertRedirect(route('archive.center', ['module' => 'emrs']));

        // The Center itself lives under Security & Administration.
        $this->actingAs($physician)->get(route('archive.center', ['module' => 'emrs']))->assertForbidden();

        $center = $this->actingAs($admin)->get(route('archive.center', ['module' => 'emrs']))->assertOk();
        $center->assertSee($patient->patient_no, false);
        $center->assertSee(route('emr.patients.restore', $patient), false);
        $center->assertSee('Duplicate test record', false);
    }

    public function test_archive_patient_requires_reason(): void
    {
        $physician = $this->makeUser('Physician');
        $patient = $this->makePatient();

        $this->actingAs($physician)
            ->post(route('emr.patients.archive', $patient))
            ->assertSessionHasErrors('reason');
        $this->assertNull($patient->fresh()->deleted_at);
    }

    public function test_restore_patient_returns_to_registry(): void
    {
        $physician = $this->makeUser('Physician');
        $patient = $this->makePatient();
        $patient->delete();

        $this->actingAs($physician)
            ->post(route('emr.patients.restore', $patient), ['reason' => 'Wrongly archived'])
            ->assertSessionHasNoErrors();

        $this->assertNull($patient->fresh()->deleted_at);
        $this->actingAs($physician)
            ->get(route('emr.patient-registry'))
            ->assertOk()
            ->assertSee($patient->patient_no, false);
    }

    public function test_restore_non_archived_patient_is_rejected(): void
    {
        $physician = $this->makeUser('Physician');
        $patient = $this->makePatient();

        $this->actingAs($physician)
            ->post(route('emr.patients.restore', $patient))
            ->assertStatus(422);
    }

    public function test_non_admin_roles_cannot_open_archive_center(): void
    {
        // Archive Center is administered under Security & Administration:
        // only the System Administrator role holds admin module access.
        $officer = $this->makeUser('Billing Officer'); // emr=READ
        $patient = $this->makePatient();
        $patient->delete();

        $this->actingAs($officer)->get(route('archive.center', ['module' => 'emrs']))->assertForbidden();
        $this->actingAs($officer)->get(route('archive.center'))->assertForbidden();
    }

    public function test_archived_user_cannot_log_in_and_tokens_sessions_are_revoked(): void
    {
        $admin = $this->makeUser('System Administrator');
        $target = $this->makeUser('Nurse');
        $target->createToken('device-before-archive');
        $sessionId = $this->insertFakeSession($target->id);

        $this->actingAs($admin)
            ->post(route('admin.users.archive', $target), ['reason' => 'Deactivated test account'])
            ->assertSessionHasNoErrors();

        $this->assertSoftDeleted('users', ['id' => $target->id]);
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->assertDatabaseMissing('sessions', ['id' => $sessionId]);

        // Drop the admin session so the login probe runs as a guest.
        auth()->guard('web')->logout();
        $this->post('/login', [
            'email' => $target->email,
            'password' => 'password',
        ]);
        $this->assertGuest();

        // Existing plain-text token is gone — Sanctum auth fails.
        $this->assertSame(0, $target->tokens()->count());
    }

    public function test_restore_user_allows_login_again(): void
    {
        $admin = $this->makeUser('System Administrator');
        $target = $this->makeUser('Nurse');
        $email = $target->email;

        $this->actingAs($admin)->post(route('admin.users.archive', $target), ['reason' => 'Deactivated test account']);
        $this->actingAs($admin)->post(route('admin.users.restore', $target), ['reason' => 'Reactivated'])->assertSessionHasNoErrors();

        $this->assertNull($target->fresh()->deleted_at);

        auth()->guard('web')->logout();
        $response = $this->post('/login', ['email' => $email, 'password' => 'password']);
        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_user_archive_blocks_self_and_last_active_admin(): void
    {
        $admin = $this->makeUser('System Administrator');

        $this->actingAs($admin)
            ->post(route('admin.users.archive', $admin))
            ->assertForbidden();

        $other = $this->makeUser('Nurse');
        $this->actingAs($admin)->post(route('admin.users.archive', $other), ['reason' => 'Deactivated test account']);
        $this->assertSoftDeleted('users', ['id' => $other->id]);

        // Two active SysAdmins: archiving the peer leaves one — allowed.
        $peer = $this->makeUser('System Administrator');
        $this->assertSame(
            2,
            User::where('role', 'System Administrator')->count()
        );
        $this->actingAs($admin)->post(route('admin.users.archive', $peer), ['reason' => 'Deactivated test account']);
        $this->assertSoftDeleted('users', ['id' => $peer->id]);
        $this->assertSame(
            1,
            User::where('role', 'System Administrator')->count(),
            'Exactly one System Administrator must remain active.'
        );

        // Sole remaining admin cannot archive themselves (self-guard first;
        // last-admin guard also blocks if role were bypassed).
        $sole = User::where('role', 'System Administrator')->firstOrFail();
        $this->actingAs($sole)
            ->post(route('admin.users.archive', $sole))
            ->assertForbidden();
        $this->assertNull($sole->fresh()->deleted_at);
    }

    public function test_force_delete_user_requires_sysadmin_password_reason_and_archive_state(): void
    {
        $physician = $this->makeUser('Physician'); // no admin module access either
        $hospitalAdmin = $this->makeUser('Hospital Administrator'); // analytics FULL, admin NONE
        $admin = $this->makeUser('System Administrator');
        $target = $this->makeUser('Nurse');
        $target->delete();

        // Non-SysAdmin → 403 (role gate in controller; module gate also 403 for physician).
        $this->actingAs($physician)
            ->delete(route('admin.users.force-delete', $target), [
                'password' => 'password',
                'reason' => 'nope',
            ])
            ->assertForbidden();
        $this->assertSoftDeleted('users', ['id' => $target->id]);

        // Missing reason → validation error.
        $this->actingAs($admin)
            ->delete(route('admin.users.force-delete', $target), [
                'password' => 'password',
            ])
            ->assertSessionHasErrors('reason');
        $this->assertSoftDeleted('users', ['id' => $target->id]);

        // Wrong password → validation error.
        $this->actingAs($admin)
            ->delete(route('admin.users.force-delete', $target), [
                'password' => 'wrong-password',
                'reason' => 'Attempt',
            ])
            ->assertSessionHasErrors('password');
        $this->assertSoftDeleted('users', ['id' => $target->id]);

        // Not yet archived → 422.
        $active = $this->makeUser('Nurse');
        $this->actingAs($admin)
            ->delete(route('admin.users.force-delete', $active), [
                'password' => 'password',
                'reason' => 'Still active',
            ])
            ->assertStatus(422);
        $this->assertNull($active->fresh()->deleted_at);

        // Self force-delete → 403.
        $this->actingAs($admin)
            ->delete(route('admin.users.force-delete', $admin), [
                'password' => 'password',
                'reason' => 'Self',
            ])
            ->assertForbidden();
        $this->assertNull($admin->fresh()->deleted_at);

        // Happy path: SysAdmin + own password + reason permanently deletes.
        $this->actingAs($admin)
            ->delete(route('admin.users.force-delete', $target), [
                'password' => 'password',
                'reason' => 'Duplicate test account',
            ])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('users', ['id' => $target->id]);
        $this->assertDatabaseHas('activity_logs', [
            'action' => "Permanently deleted user account {$target->name}",
        ]);

        unset($hospitalAdmin);
    }

    public function test_no_force_delete_routes_for_patients_or_invoices_and_old_destroy_routes_removed(): void
    {
        $this->assertFalse(Route::has('emr.patients.force-delete'));
        $this->assertFalse(Route::has('billing.invoices.force-delete'));
        $this->assertFalse(Route::has('emr.patients.destroy'));
        $this->assertFalse(Route::has('admin.users.destroy'));
        $this->assertFalse(Route::has('analytics.reports.schedule.destroy'));

        $this->assertTrue(Route::has('admin.users.force-delete'));
        $this->assertTrue(Route::has('analytics.reports.schedule.force-delete'));
    }

    public function test_schedule_archive_restore_and_force_delete(): void
    {
        $analyst = $this->makeUser('Data Analyst'); // analytics=FULL
        $admin = $this->makeUser('System Administrator');
        $schedule = $this->makeSchedule();

        $this->actingAs($analyst)
            ->post(route('analytics.reports.schedule.archive', $schedule))
            ->assertSessionHasNoErrors();
        $this->assertSoftDeleted('scheduled_reports', ['id' => $schedule->id]);

        $archivePage = $this->actingAs($admin)->get(route('archive.center', ['module' => 'hads']))->assertOk();
        $archivePage->assertSee($schedule->report_name, false);
        $archivePage->assertSee(route('analytics.reports.schedule.restore', $schedule->id), false);

        // Analyst cannot force-delete (SysAdmin only).
        $this->actingAs($analyst)
            ->delete(route('analytics.reports.schedule.force-delete', $schedule), [
                'password' => 'password',
                'reason' => 'nope',
            ])
            ->assertForbidden();
        $this->assertSoftDeleted('scheduled_reports', ['id' => $schedule->id]);

        // Missing reason blocked.
        $this->actingAs($admin)
            ->delete(route('analytics.reports.schedule.force-delete', $schedule), [
                'password' => 'password',
            ])
            ->assertSessionHasErrors('reason');
        $this->assertSoftDeleted('scheduled_reports', ['id' => $schedule->id]);

        // Restore first — non-archived force-delete is 422.
        $this->actingAs($analyst)
            ->post(route('analytics.reports.schedule.restore', $schedule), ['reason' => 'Needed again'])
            ->assertSessionHasNoErrors();
        $this->assertNull($schedule->fresh()->deleted_at);

        $this->actingAs($admin)
            ->delete(route('analytics.reports.schedule.force-delete', $schedule), [
                'password' => 'password',
                'reason' => 'Active schedule',
            ])
            ->assertStatus(422);

        // Re-archive and force-delete for real.
        $this->actingAs($analyst)->post(route('analytics.reports.schedule.archive', $schedule));
        $this->actingAs($admin)
            ->delete(route('analytics.reports.schedule.force-delete', $schedule), [
                'password' => 'password',
                'reason' => 'Obsolete report',
            ])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('scheduled_reports', ['id' => $schedule->id]);
        $this->assertDatabaseHas('activity_logs', [
            'action' => "Permanently deleted scheduled report {$schedule->report_name}",
        ]);
    }

    public function test_active_schedule_cannot_archive_until_paused(): void
    {
        $analyst = $this->makeUser('Data Analyst');
        $schedule = $this->makeSchedule('Active');

        $this->actingAs($analyst)
            ->post(route('analytics.reports.schedule.archive', $schedule))
            ->assertSessionHasErrors('archive');
        $this->assertNull($schedule->fresh()->deleted_at);

        // JSON callers get a 422 with the same message.
        $this->actingAs($analyst)
            ->postJson(route('analytics.reports.schedule.archive', $schedule))
            ->assertStatus(422)
            ->assertJson(['success' => false]);
        $this->assertNull($schedule->fresh()->deleted_at);
    }

    public function test_invoice_archive_page_and_restore_require_step_up(): void
    {
        $officer = $this->makeUser('Billing Officer');
        $admin = $this->makeUser('System Administrator');
        $invoice = $this->makeInvoice($this->makePatient());

        $this->actingAs($officer)->post(route('billing.invoices.void', $invoice), [
            'password' => 'password',
            'reason' => 'Duplicate entry',
        ])->assertSessionHasNoErrors();
        $this->assertSoftDeleted('invoices', ['id' => $invoice->id]);

        $archivePage = $this->actingAs($admin)->get(route('archive.center', ['module' => 'bdms']))->assertOk();
        $archivePage->assertSee($invoice->invoice_no, false);
        $archivePage->assertSee(route('billing.invoices.restore', $invoice), false);
        $archivePage->assertSee('Duplicate entry', false);
        $this->assertStringNotContainsString('billing/invoices/'.$invoice->id.'/force-delete', $archivePage->getContent());

        // The void above opened a step-up freshness window, which by design covers a
        // short burst of related work. Drop it so these exercise the failure
        // paths rather than sailing through on the earlier verification.
        $this->flushSession();

        // Wrong verification → error, still archived.
        $this->actingAs($officer)->post(route('billing.invoices.restore', $invoice), [
            'password' => 'wrong-password',
            'reason' => 'Bad verification',
        ])->assertSessionHasErrors('step_up');
        $this->assertSoftDeleted('invoices', ['id' => $invoice->id]);

        // No verification supplied at all → error.
        $this->actingAs($officer)->post(route('billing.invoices.restore', $invoice), [
            'reason' => 'No verification',
        ])->assertSessionHasErrors('step_up');
        $this->assertSoftDeleted('invoices', ['id' => $invoice->id]);

        // Correct verification restores; reversal payment row is preserved.
        $refundedBefore = DB::table('payments')
            ->where('invoice_id', $invoice->id)
            ->where('status', 'Refunded')
            ->count();
        $this->assertSame(1, $refundedBefore);

        $this->actingAs($officer)->post(route('billing.invoices.restore', $invoice), [
            'password' => 'password',
            'reason' => 'Wrongly voided',
        ])->assertSessionHasNoErrors();

        $this->assertNull($invoice->fresh()->deleted_at);
        $this->assertSame(
            $refundedBefore,
            DB::table('payments')->where('invoice_id', $invoice->id)->where('status', 'Refunded')->count()
        );
    }

    public function test_archived_patient_blocks_duplicate_patient_no_generation(): void
    {
        $physician = $this->makeUser('Physician');
        $patient = $this->makePatient();
        $patientNo = $patient->patient_no;
        $patient->delete();

        // Registry store assigns nextPatientNo — must not reuse archived patient_no.
        $this->actingAs($physician)->post(route('emr.patients.store'), [
            'first_name' => 'New',
            'last_name' => 'Patient',
            'birth_date' => '1995-05-05',
            'gender' => 'Female',
            'status' => 'Outpatient',
        ])->assertSessionHasNoErrors();

        $this->assertSame(
            1,
            Patient::withTrashed()->where('patient_no', $patientNo)->count(),
            'Archived patient_no must remain unique.'
        );
        $new = Patient::where('first_name', 'New')->firstOrFail();
        $this->assertNotSame($patientNo, $new->patient_no);
    }

    public function test_observer_logs_archived_vs_force_deleted(): void
    {
        $patient = $this->makePatient();
        $patient->delete();

        $this->assertTrue(
            ActivityLog::where('action', 'Archived patient '.$patient->patient_no)->exists()
                || ActivityLog::where('action', 'like', '%Archived patient%')->exists()
        );
        // Explicit controller log wording.
        $this->assertTrue(
            ActivityLog::where('action', 'like', "Archived patient %({$patient->patient_no})%")->exists()
            || ActivityLog::where('action', 'like', "%{$patient->patient_no}%")->exists()
        );
    }

    public function test_non_admin_analytics_role_cannot_open_archive_center(): void
    {
        $officer = $this->makeUser('Billing Officer'); // analytics=READ
        $schedule = $this->makeSchedule();
        $schedule->delete();

        $this->actingAs($officer)->get(route('archive.center', ['module' => 'hads']))->assertForbidden();
    }
}
