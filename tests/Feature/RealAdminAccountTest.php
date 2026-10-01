<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\MfaService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * The one real (non-demo) account must survive a reseed.
 *
 * Every other seeded account is a fictional staff member on the
 * undeliverable hospital.com domain. This one is a real mailbox, so losing it
 * to `migrate:fresh` means a human being has to be recreated by hand — which
 * is exactly what happened once already.
 */
class RealAdminAccountTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Set through config() rather than putenv(): the seeder reads
        // config('demo.*') so these are the authoritative values, and .env is
        // already resolved into config by the time a test runs.
        config([
            'demo.real_admin_email' => 'turbanada.jeric.villamor@gmail.com',
            'demo.real_admin_name' => 'Jeric Turbanada',
            'demo.real_admin_department' => 'Information Technology',
            'demo.real_admin_emp_id' => 'EMP-0000',
            'demo.real_admin_password' => 'TurbanadaAdmin2026',
        ]);
    }

    public function test_the_seeder_creates_the_real_admin_account(): void
    {
        $this->seed(DatabaseSeeder::class);

        $user = User::where('email', 'turbanada.jeric.villamor@gmail.com')->first();

        $this->assertNotNull($user, 'The real admin account must be recreated by the seeder.');
        $this->assertSame('Jeric Turbanada', $user->name);
        $this->assertSame('System Administrator', $user->role);
        $this->assertSame('Active', $user->status);
        $this->assertNull($user->deleted_at);
    }

    public function test_only_the_real_admin_sits_on_a_deliverable_mailbox(): void
    {
        $this->seed(DatabaseSeeder::class);

        // Staff accounts share the hospital.com domain so a seeded invoice or
        // claim notification cannot reach a real inbox. The real admin is the
        // single deliberate exception. SQL operator precedence needs the OR
        // group bracketed, or the NOT NULL filter binds to the second branch
        // only and the admin's own row matches.
        $realDomainStaff = User::where('email', '!=', 'turbanada.jeric.villamor@gmail.com')
            ->where(function ($q) {
                $q->where('email', 'like', '%@gmail.com')
                    ->orWhere('email', 'like', '%@mail.com');
            })
            ->count();

        $this->assertSame(0, $realDomainStaff, 'No staff account may sit on a deliverable mailbox.');
    }

    public function test_the_real_admin_is_seeded_with_email_mfa_already_enrolled(): void
    {
        $this->seed(DatabaseSeeder::class);

        $user = User::where('email', 'turbanada.jeric.villamor@gmail.com')->firstOrFail();

        $this->assertTrue(MfaService::hasEnabledMfa($user), 'MFA must read as enrolled.');
        $this->assertSame('email', $user->mfa_method, 'Email codes are the method that reaches a real inbox.');
        $this->assertSame('Enabled', $user->mfa);
        $this->assertNotNull($user->two_factor_confirmed_at);
        $this->assertNull($user->two_factor_secret, 'Email MFA stores no shared secret.');
    }

    public function test_the_seeded_recovery_codes_are_hashed_and_decryptable(): void
    {
        $this->seed(DatabaseSeeder::class);

        $user = User::where('email', 'turbanada.jeric.villamor@gmail.com')->firstOrFail();
        $codes = json_decode(Crypt::decryptString($user->two_factor_recovery_codes), true);

        $this->assertCount(8, $codes);
        // Stored as bcrypt hashes, matching MfaService::enableEmail(). The
        // plaintext is deliberately unrecoverable, so the shape to assert is
        // the hash — not the original XXXX-XXXX-XXXX code.
        foreach ($codes as $code) {
            $this->assertTrue(Hash::isHashed($code), 'Recovery codes must be stored hashed.');
        }
    }

    /**
     * Not a user account, but the same risk in the same seed: the fictional
     * patients carry @mail.com addresses, which is a live free-mail
     * provider.
     *
     * The deliverable half is closed: `send_invoice_email` and
     * `notify_claim_status` now seed '0', so nothing in a demo actually
     * reaches those addresses. This stays as a tripwire so that the mitigation
     * cannot be quietly reverted, and so the remaining half — moving the
     * addresses to a reserved TLD — stays visible. Tracked in #59.
     */
    public function test_seeded_patient_addresses_are_deliverable_but_nothing_is_configured_to_send_to_them(): void
    {
        $this->seed(DatabaseSeeder::class);

        $onRealMailbox = \App\Models\Patient::where('email', 'like', '%@mail.com')->count();

        $this->assertGreaterThan(
            0,
            $onRealMailbox,
            'No seeded patient address is deliverable — the #59 reserved-TLD migration may be done.'
        );

        // The mitigation: with both off, creating an invoice for one of these
        // patients cannot mail a live third party.
        foreach (['send_invoice_email', 'notify_claim_status'] as $key) {
            $this->assertSame(
                '0',
                (string) \App\Models\Setting::where('setting_key', $key)->value('setting_value'),
                "{$key} is on, so a demo invoice would be delivered to an @mail.com address. See #59."
            );
        }
    }

    public function test_the_real_admin_is_not_blocked_by_the_mfa_gate(): void
    {
        $this->seed(DatabaseSeeder::class);

        $user = User::where('email', 'turbanada.jeric.villamor@gmail.com')->firstOrFail();

        // The gate stays off in the seed, so an unenrolled demo account can be
        // logged into for a walkthrough, but the real admin is also not
        // stranded behind a screen if the mailer is misconfigured.
        $this->assertFalse(MfaService::requiresMfa($user));
    }

    public function test_the_seeded_password_authenticates(): void
    {
        $this->seed(DatabaseSeeder::class);

        $user = User::where('email', 'turbanada.jeric.villamor@gmail.com')->firstOrFail();

        $this->assertTrue(Hash::check('TurbanadaAdmin2026', $user->password));
    }

    public function test_the_real_admin_can_reach_the_admin_module(): void
    {
        $this->seed(DatabaseSeeder::class);

        $user = User::where('email', 'turbanada.jeric.villamor@gmail.com')->firstOrFail();

        $this->assertTrue($user->canAccessModule('admin'));
        $this->assertTrue($user->canEditModule('admin'));
    }

    public function test_a_second_seed_run_does_not_duplicate_or_re_enrol_the_account(): void
    {
        $this->seed(DatabaseSeeder::class);
        $first = User::where('email', 'turbanada.jeric.villamor@gmail.com')->firstOrFail();
        $confirmedAt = $first->two_factor_confirmed_at;
        $recoveryCodes = $first->two_factor_recovery_codes;

        // updateOrCreate must make this account idempotent, and re-running must
        // not invalidate an existing enrolment or rotate recovery codes out
        // from under the user.
        //
        // The rest of the seeder is not idempotent (it uses create(), and
        // patients.patient_no is unique), so exercise just the account writer
        // by invoking it directly on a fresh seeder instance.
        $seeder = new class extends DatabaseSeeder
        {
            public function runRealAdminOnly(): void
            {
                $this->seedRealAdmin();
            }
        };

        $seeder->runRealAdminOnly();

        $this->assertSame(1, User::where('email', 'turbanada.jeric.villamor@gmail.com')->count());
        $this->assertEquals($confirmedAt, $first->fresh()->two_factor_confirmed_at);
        $this->assertSame($recoveryCodes, $first->fresh()->two_factor_recovery_codes);
    }

    public function test_no_real_admin_is_seeded_when_the_email_is_not_configured(): void
    {
        // A deployment that has not opted in must not silently gain an account.
        config(['demo.real_admin_email' => '']);

        $this->seed(DatabaseSeeder::class);

        $this->assertSame(0, User::where('email', 'like', '%@gmail.com')->count());
        $this->assertGreaterThan(0, User::count(), 'The demo accounts are still seeded.');
    }

    public function test_a_half_configured_real_admin_is_skipped_rather_than_broken(): void
    {
        // An email with no password (or vice versa) must not produce an
        // account that can never be logged into, and must not fall back to
        // the shared demo password.
        foreach ([['demo.real_admin_password' => ''], ['demo.real_admin_name' => '']] as $partial) {
            config($partial + [
                'demo.real_admin_email' => 'turbanada.jeric.villamor@gmail.com',
                'demo.real_admin_name' => 'Jeric Turbanada',
                'demo.real_admin_password' => 'TurbanadaAdmin2026',
            ]);

            $seeder = new class extends DatabaseSeeder
            {
                public function runRealAdminOnly(): void
                {
                    $this->seedRealAdmin();
                }
            };
            $seeder->runRealAdminOnly();

            $this->assertSame(
                0,
                User::where('email', 'turbanada.jeric.villamor@gmail.com')->count(),
                'Incomplete configuration must skip the account, not create an unusable one.'
            );
        }
    }
}
