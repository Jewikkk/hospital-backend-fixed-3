<?php

namespace Tests\Feature;

use App\Models\Patient;
use App\Models\User;
use App\Services\MfaService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The seeder must actually produce a usable demo.
 *
 * Nothing else in the suite runs the seeder, and the README documents only
 * `php artisan migrate --force` — so the seed path had no coverage at all and
 * could rot silently. These assertions are deliberately about *reachability*:
 * a seed run that fills tables but locks every login out of the app is not a
 * working demo, and that failure mode is invisible from row counts alone.
 */
class SeederSmokeTest extends TestCase
{
    use RefreshDatabase;

    private function runSeeder(): void
    {
        $this->seed(DatabaseSeeder::class);
    }

    public function test_the_seeder_completes_without_error(): void
    {
        $this->runSeeder();

        // Core entities every screen and the analytics layer depend on.
        $this->assertGreaterThan(0, User::count());
        $this->assertGreaterThan(0, Patient::count());
        $this->assertGreaterThan(0, \App\Models\Admission::count());
        $this->assertGreaterThan(0, \App\Models\Invoice::count());
        $this->assertGreaterThan(0, \App\Models\Payment::count());
        $this->assertGreaterThan(0, \App\Models\Claim::count());
        $this->assertGreaterThan(0, \App\Models\ClaimDocument::count());
    }

    public function test_every_seeded_invoice_has_line_items(): void
    {
        $this->runSeeder();

        foreach (\App\Models\Invoice::with('items')->get() as $invoice) {
            $this->assertGreaterThan(
                0,
                $invoice->items->count(),
                "Invoice {$invoice->invoice_no} was seeded with no line items, so its total has nothing to itemise."
            );
        }
    }

    public function test_every_seeded_payment_belongs_to_its_invoices_patient(): void
    {
        // storePayment enforces this ("The selected invoice does not belong to
        // the chosen patient"), so seeded data that violates it is a state the
        // application itself considers impossible.
        $this->runSeeder();

        $mismatched = \App\Models\Payment::query()
            ->join('invoices', 'payments.invoice_id', '=', 'invoices.id')
            ->whereNull('invoices.deleted_at')
            ->whereColumn('payments.patient_id', '!=', 'invoices.patient_id')
            ->count();

        $this->assertSame(
            0,
            $mismatched,
            'Seeded payments must pay their own patient\'s invoice, as storePayment now requires.'
        );
    }

    public function test_seeded_admissions_are_not_discharged_before_admission(): void
    {
        // averageLengthOfStay() does not clamp, so a negative stay silently
        // drags the headline ALOS figure down.
        $this->runSeeder();

        $impossible = \App\Models\Admission::query()
            ->whereNotNull('discharge_date')
            ->whereColumn('discharge_date', '<', 'admission_date')
            ->count();

        $this->assertSame(0, $impossible, 'An admission cannot be discharged before it starts.');
    }

    public function test_seeded_invoices_carry_a_due_date(): void
    {
        // Invoice::isPastDue() returns false for a null due date, so an invoice
        // seeded without one can never become Overdue and the nightly
        // billing:refresh-overdue command has nothing to act on.
        $this->runSeeder();

        $this->assertSame(0, \App\Models\Invoice::whereNull('due_date')->count());
    }

    public function test_no_seeded_user_is_blocked_from_the_app_by_mfa(): void
    {
        // The original failure: all three mfa_required_* gates were on while
        // nothing set two_factor_confirmed_at, so EnsureMfaEnrolled redirected
        // all 12 logins — including the System Administrator — to MFA setup and
        // nobody could reach a module page.
        $this->runSeeder();

        $blocked = User::query()
            ->get()
            ->filter(fn (User $user) => MfaService::requiresMfa($user) && ! MfaService::hasEnabledMfa($user))
            ->pluck('name');

        $this->assertSame(
            [],
            $blocked->values()->all(),
            'A seeded account must be able to log in and use the app without first enrolling MFA.'
        );
    }

    public function test_the_seeded_system_administrator_can_reach_a_module_page(): void
    {
        $this->runSeeder();

        $admin = User::where('role', 'System Administrator')->firstOrFail();
        $this->assertFalse($admin->hasEnabledMfa());

        // The real proof that EnsureMfaEnrolled let the request through is the
        // 200: the gate would have answered 302 to profile.edit?tab=security.
        // Asserting on the string is unreliable — the navbar carries a
        // permanent "Security (MFA)" link to that same route in every page.
        $this->actingAs($admin)->get(route('dashboard'))->assertOk();
    }

    public function test_the_mfa_label_never_claims_enabled_for_an_unenrolled_account(): void
    {
        // users.mfa is a display-only column (User.php:120) that MfaService
        // keeps in sync on real enrolment, and users-table.blade.php renders
        // it. Seeding 'Enabled' against a null two_factor_confirmed_at made
        // Users & Roles report MFA for accounts that had none.
        $this->runSeeder();

        $liars = User::query()
            ->where('mfa', 'Enabled')
            ->whereNull('two_factor_confirmed_at')
            ->pluck('name');

        $this->assertSame([], $liars->values()->all());
    }

    public function test_at_least_one_active_account_exists_per_demoable_role(): void
    {
        $this->runSeeder();

        foreach (['System Administrator', 'Billing Officer', 'Claims Officer'] as $role) {
            $active = User::where('role', $role)->where('status', 'Active')->count();
            $this->assertGreaterThan(0, $active, "No active seeded login for {$role}.");
        }
    }
}
