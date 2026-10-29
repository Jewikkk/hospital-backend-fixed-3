<?php

namespace Tests\Feature;

use App\Models\Consent;
use App\Models\DataSubjectRequest;
use App\Models\Patient;
use App\Models\PatientAccount;
use App\Models\PatientNotification;
use App\Models\PrivacyIncident;
use App\Models\PrivacyNotice;
use App\Models\RetentionPolicy;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Privacy & Data Protection governance (SAS).
 *
 * Everything here requires admin-module access. DSRs carry a settings
 * backed internal target (never a statutory claim), incidents stay
 * staff-only with patient visibility flowing solely through approved
 * addressed notifications, and every transition is audited.
 */
class PrivacyGovernanceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake([
            'api.pwnedpasswords.com*' => Http::response("000001111122222333334444455555666667:3\n", 200),
        ]);
    }

    private function makeAdmin(): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => 'System Administrator', 'status' => 'Active'])->save();

        return $user->refresh();
    }

    private function makePatient(): Patient
    {
        return Patient::create([
            'patient_no' => 'P-PG-'.uniqid(),
            'first_name' => 'Privacy',
            'last_name' => 'Governance',
            'birth_date' => '1990-01-01',
            'gender' => 'Female',
        ]);
    }

    public function test_non_admin_roles_cannot_reach_privacy_pages(): void
    {
        $officer = User::factory()->create();
        $officer->forceFill(['role' => 'Billing Officer', 'status' => 'Active'])->save();

        foreach (['admin.privacy.index', 'admin.privacy.notices', 'admin.privacy.requests', 'admin.privacy.incidents', 'admin.privacy.retention', 'admin.privacy.accounts'] as $route) {
            $this->actingAs($officer)->get(route($route))->assertForbidden();
        }
    }

    public function test_notices_version_and_publish(): void
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin)->post(route('admin.privacy.notices.store'), [
            'title' => 'Patient Privacy Notice',
            'version' => '2026.1',
            'body' => 'What we collect and why.',
            'effective_at' => now()->toDateString(),
        ])->assertSessionHasNoErrors();

        $notice = PrivacyNotice::where('version', '2026.1')->firstOrFail();
        $this->assertFalse($notice->is_published);

        $this->actingAs($admin)->post(route('admin.privacy.notices.toggle', $notice))->assertSessionHasNoErrors();
        $this->assertTrue($notice->fresh()->is_published);
    }

    public function test_dsr_lifecycle_carries_internal_target_and_audit(): void
    {
        $admin = $this->makeAdmin();
        $patient = $this->makePatient();

        // Filed without an explicit target: computed from the SAS setting
        // (15-day proposed default when unconfigured).
        $dsr = DataSubjectRequest::create([
            'patient_id' => $patient->id,
            'filed_by_name' => 'Portal Tester',
            'type' => 'Correction',
            'details' => 'My diagnosis looks wrong.',
            'status' => DataSubjectRequest::STATUS_SUBMITTED,
            'received_on' => now()->toDateString(),
            'target_on' => now()->addDays(15)->toDateString(),
        ]);

        $this->assertFalse($dsr->isOverdueTarget());

        $this->actingAs($admin)->post(route('admin.privacy.requests.update', $dsr), [
            'status' => 'In Review',
            'assigned_officer_name' => 'Privacy Officer',
        ])->assertSessionHasNoErrors();

        $this->actingAs($admin)->post(route('admin.privacy.requests.update', $dsr), [
            'status' => 'Resolved',
            'resolution' => 'Record reviewed with the attending physician; corrected.',
        ])->assertSessionHasNoErrors();

        $resolved = $dsr->fresh();
        $this->assertSame('Resolved', $resolved->status);
        $this->assertNotNull($resolved->resolved_at);
        $this->assertDatabaseHas('activity_logs', [
            'action' => "Updated data-subject request #{$dsr->id} to Resolved",
        ]);
    }

    public function test_patient_files_dsr_from_portal_and_tracks_it(): void
    {
        $patient = $this->makePatient();
        $account = PatientAccount::create([
            'name' => 'DSR Filer',
            'email' => 'dsr-'.uniqid().'@example.com',
            'password' => 'Password1!',
        ]);
        $account->forceFill([
            'patient_id' => $patient->id,
            'status' => PatientAccount::STATUS_ACTIVE,
            'email_verified_at' => now(),
        ])->save();

        $this->actingAs($account, 'patient')->post(route('portal.requests.store'), [
            'type' => 'Access',
            'details' => 'I would like a copy of my records.',
        ])->assertSessionHasNoErrors();

        $dsr = DataSubjectRequest::where('patient_id', $patient->id)->firstOrFail();
        $this->assertSame('Submitted', $dsr->status);
        $this->assertSame(now()->addDays(15)->toDateString(), $dsr->target_on->toDateString());

        $this->actingAs($account, 'patient')->get(route('portal.requests'))->assertOk()->assertSee('Access', false);
    }

    public function test_dsr_reference_resolves_owned_records_and_ignores_others(): void
    {
        $mine = $this->makePatient();
        $theirs = $this->makePatient();
        $account = PatientAccount::create([
            'name' => 'DSR Referencer',
            'email' => 'dsrref-'.uniqid().'@example.com',
            'password' => 'Password1!',
        ]);
        $account->forceFill([
            'patient_id' => $mine->id,
            'status' => PatientAccount::STATUS_ACTIVE,
            'email_verified_at' => now(),
        ])->save();

        $visit = \App\Models\Admission::create([
            'admission_no' => 'ADM-DSR-'.uniqid(),
            'patient_id' => $mine->id,
            'admission_date' => now()->subDay(),
            'admission_type' => 'Emergency',
            'department' => 'Surgery',
            'status' => 'Discharged',
        ]);
        $foreign = \App\Models\Admission::create([
            'admission_no' => 'ADM-DSR-'.uniqid(),
            'patient_id' => $theirs->id,
            'admission_date' => now()->subDay(),
            'admission_type' => 'Emergency',
            'department' => 'Surgery',
            'status' => 'Discharged',
        ]);

        // Owned reference is stored and shown back.
        $this->actingAs($account, 'patient')->post(route('portal.requests.store'), [
            'type' => 'Correction',
            'details' => 'Wrong diagnosis on this visit.',
            'related' => 'admission:'.$visit->id,
        ])->assertSessionHasNoErrors();

        $owned = DataSubjectRequest::orderByDesc('id')->firstOrFail();
        $this->assertSame('admission', $owned->related_type);
        $this->assertSame('Visit '.$visit->admission_no, $owned->related_label);

        // Another patient's record silently becomes a general request —
        // never an error that would confirm the ID exists.
        $this->actingAs($account, 'patient')->post(route('portal.requests.store'), [
            'type' => 'Correction',
            'details' => 'Probing.',
            'related' => 'admission:'.$foreign->id,
        ])->assertSessionHasNoErrors();

        $general = DataSubjectRequest::orderByDesc('id')->firstOrFail();
        $this->assertNull($general->related_type);
        $this->assertNull($general->related_label);
    }

    public function test_dsr_detail_tracker_and_patient_withdrawal(): void
    {
        $patient = $this->makePatient();
        $other = $this->makePatient();
        $account = PatientAccount::create([
            'name' => 'DSR Tracker',
            'email' => 'dsrtrack-'.uniqid().'@example.com',
            'password' => 'Password1!',
        ]);
        $account->forceFill([
            'patient_id' => $patient->id,
            'status' => PatientAccount::STATUS_ACTIVE,
            'email_verified_at' => now(),
        ])->save();
        $stranger = PatientAccount::create([
            'name' => 'DSR Stranger',
            'email' => 'dsrstranger-'.uniqid().'@example.com',
            'password' => 'Password1!',
        ]);
        $stranger->forceFill([
            'patient_id' => $other->id,
            'status' => PatientAccount::STATUS_ACTIVE,
            'email_verified_at' => now(),
        ])->save();

        $dsr = DataSubjectRequest::create([
            'patient_id' => $patient->id,
            'filed_by_account_id' => $account->id,
            'type' => 'Correction',
            'details' => 'Please check.',
            'status' => DataSubjectRequest::STATUS_SUBMITTED,
            'received_on' => now()->toDateString(),
            'target_on' => now()->addDays(15)->toDateString(),
        ]);

        // Detail shows the tracker and the internal-target wording.
        $html = $this->actingAs($account, 'patient')->get(route('portal.requests.show', $dsr))->assertOk()->getContent();
        $this->assertStringContainsString('In Review', $html);
        $this->assertStringContainsString('internal target, not a legal deadline', $html);

        // Another patient's detail URL is a 404.
        $this->actingAs($stranger, 'patient')->get(route('portal.requests.show', $dsr))->assertNotFound();
        $this->actingAs($stranger, 'patient')->post(route('portal.requests.withdraw', $dsr))->assertNotFound();

        // Owner withdraws an open request; withdrawing twice is refused.
        $this->actingAs($account, 'patient')->post(route('portal.requests.withdraw', $dsr))->assertSessionHasNoErrors();
        $this->assertSame('Withdrawn', $dsr->fresh()->status);
        $this->actingAs($account, 'patient')->post(route('portal.requests.withdraw', $dsr))->assertStatus(422);
    }

    public function test_incident_stays_staff_only_and_notifications_are_approved_per_patient(): void
    {
        $admin = $this->makeAdmin();
        $patient = $this->makePatient();

        $this->actingAs($admin)->post(route('admin.privacy.incidents.store'), [
            'title' => 'Misdirected lab email',
            'details' => 'INTERNAL: results sent to the wrong address. Evidence in ticket 441.',
            'discovered_at' => now()->subDay()->format('Y-m-d\TH:i'),
            'affected_data' => 'One lab report',
            'severity' => 'High',
        ])->assertSessionHasNoErrors();

        $incident = PrivacyIncident::firstOrFail();
        // 72-hour notification clock from discovery.
        $this->assertEqualsWithDelta(
            $incident->discovered_at->addHours(72)->timestamp,
            $incident->notification_due_at->timestamp,
            120
        );

        // Non-admin staff cannot open the register.
        $officer = User::factory()->create();
        $officer->forceFill(['role' => 'Claims Officer', 'status' => 'Active'])->save();
        $this->actingAs($officer)->get(route('admin.privacy.incidents.show', $incident))->assertForbidden();

        // Approve an addressed, patient-safe notice.
        $this->actingAs($admin)->post(route('admin.privacy.incidents.notify', $incident), [
            'patient_id' => $patient->id,
            'title' => 'Notice about your lab report',
            'body' => 'Your report was briefly sent to the wrong address. It has been contained.',
        ])->assertSessionHasNoErrors();

        $notification = PatientNotification::firstOrFail();
        $this->assertSame('Approved', $notification->status);

        // Withdraw hides it again.
        $this->actingAs($admin)->post(route('admin.privacy.notifications.withdraw', $notification))->assertSessionHasNoErrors();
        $this->assertSame('Withdrawn', $notification->fresh()->status);
    }

    public function test_retention_rules_require_dpo_sign_off(): void
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin)->post(route('admin.privacy.retention.store'), [
            'record_type' => 'Patient records',
            'retention_period' => '15 years after last visit',
            'archival_rule' => 'Archive-only, never hard-delete',
        ])->assertSessionHasNoErrors();

        $policy = RetentionPolicy::firstOrFail();
        $this->assertNull($policy->dpo_signed_at);

        $this->actingAs($admin)->post(route('admin.privacy.retention.sign', $policy))->assertSessionHasNoErrors();
        $this->assertNotNull($policy->fresh()->dpo_signed_at);
    }

    public function test_account_linking_activates_and_records_consent(): void
    {
        $admin = $this->makeAdmin();
        $patient = $this->makePatient();
        $account = PatientAccount::create([
            'name' => 'Link Me',
            'email' => 'link-'.uniqid().'@example.com',
            'password' => 'Password1!',
        ]);

        $this->actingAs($admin)->post(route('admin.privacy.accounts.link', $account), [
            'patient_id' => $patient->id,
        ])->assertSessionHasNoErrors();

        $account->refresh();
        $this->assertSame(PatientAccount::STATUS_ACTIVE, $account->status);
        $this->assertSame($patient->id, (int) $account->patient_id);
        $this->assertDatabaseHas('consents', [
            'patient_id' => $patient->id,
            'type' => 'Portal Access',
            'withdrawn_at' => null,
        ]);
        $this->assertDatabaseHas('activity_logs', [
            'action' => "Linked portal account {$account->email} to {$patient->patient_no} and activated it",
        ]);
    }

    public function test_patient_search_supports_linking_and_hides_archived(): void
    {
        $admin = $this->makeAdmin();
        $visible = $this->makePatient();
        $archived = $this->makePatient();
        $archived->delete();

        $response = $this->actingAs($admin)
            ->getJson(route('admin.privacy.patients.search', ['q' => substr($visible->patient_no, 0, 8)]))
            ->assertOk();

        $ids = collect($response->json('patients'))->pluck('id')->all();
        $this->assertContains($visible->id, $ids);
        $this->assertNotContains($archived->id, $ids);

        $first = collect($response->json('patients'))->firstWhere('id', $visible->id);
        $this->assertSame($visible->patient_no, $first['patient_no']);
        $this->assertArrayHasKey('birth_date', $first);
        // Identity confirmation only: no contact details or clinical content.
        $this->assertArrayNotHasKey('contact_number', $first);
        $this->assertArrayNotHasKey('email', $first);

        // Too short is refused; non-admins are blocked entirely.
        $this->actingAs($admin)->getJson(route('admin.privacy.patients.search', ['q' => 'x']))->assertStatus(422);

        $officer = User::factory()->create();
        $officer->forceFill(['role' => 'Billing Officer', 'status' => 'Active'])->save();
        $this->actingAs($officer)->getJson(route('admin.privacy.patients.search', ['q' => 'test']))->assertForbidden();
    }

    public function test_sidebar_links_portal_accounts_with_pending_badge(): void
    {
        $admin = $this->makeAdmin();
        PatientAccount::create([
            'name' => 'Waiting Room',
            'email' => 'waiting-'.uniqid().'@example.com',
            'password' => 'Password1!',
        ]);

        $html = $this->actingAs($admin)->get(route('admin.users-roles'))->assertOk()->getContent();

        $this->assertStringContainsString(route('admin.privacy.accounts'), $html);
        $this->assertStringContainsString('Portal Accounts', $html);
        $this->assertStringContainsString('submenu-badge', $html);
    }

    public function test_accounts_table_shows_verification_progress(): void
    {
        $admin = $this->makeAdmin();
        $patient = $this->makePatient();

        $unverified = PatientAccount::create([
            'name' => 'No Mail',
            'email' => 'nomail-'.uniqid().'@example.com',
            'password' => 'Password1!',
        ]);
        $verified = PatientAccount::create([
            'name' => 'Has Mail',
            'email' => 'hasmail-'.uniqid().'@example.com',
            'password' => 'Password1!',
        ]);
        $verified->forceFill(['email_verified_at' => now()])->save();
        $linked = PatientAccount::create([
            'name' => 'Linked Person',
            'email' => 'linked-'.uniqid().'@example.com',
            'password' => 'Password1!',
        ]);
        $linked->forceFill([
            'patient_id' => $patient->id,
            'status' => PatientAccount::STATUS_ACTIVE,
            'email_verified_at' => now(),
        ])->save();

        $html = $this->actingAs($admin)->get(route('admin.privacy.accounts'))->assertOk()->getContent();

        $this->assertStringContainsString('Email unverified · unlinked', $html);
        $this->assertStringContainsString('Email verified · awaiting link', $html);
        $this->assertStringContainsString('Linked · '.$patient->patient_no, $html);

        unset($unverified, $verified, $linked);
    }
}
