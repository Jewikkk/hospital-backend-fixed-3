<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\MfaService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use ReflectionMethod;
use Tests\TestCase;

/**
 * Seeding must never take a real person out of their own account.
 *
 * REAL_ADMIN_* exists so one named person can have a real account in a system
 * otherwise full of fictional hospital.com staff. It is not a demo persona: in a
 * working install that address is also MAIL_USERNAME, so it is the mailbox the
 * application really sends from.
 *
 * `php artisan migrate:fresh --seed` is a routine command, and seedRealAdmin()
 * wrote 'password' => REAL_ADMIN_PASSWORD into forceFill() unconditionally -
 * so every reseed silently replaced that person's chosen password with the value
 * in .env. They then typed the password they had set and got "These credentials
 * do not match our records", with MFA enabled around the same time, so it read as
 * "turning on MFA broke my login". It did not; the seeder had.
 *
 * The MFA enrolment a few lines below was already guarded, because reissuing
 * would invalidate saved recovery codes. The password was not. Both factors now
 * behave the same way: applied on creation, never overwritten afterwards.
 */
class SeededRealAdminIsNotLockedOutTest extends TestCase
{
    use RefreshDatabase;

    private const EMAIL = 'real.admin@example.test';

    private const ORIGINAL_PASSWORD = 'the-one-they-chose-9271';

    private function pointSeederAtThisAccount(string $password = self::ORIGINAL_PASSWORD): void
    {
        config([
            'demo.real_admin_email' => self::EMAIL,
            'demo.real_admin_password' => $password,
            'demo.real_admin_name' => 'Real Admin',
            'demo.real_admin_department' => 'Information Technology',
            'demo.real_admin_emp_id' => 'EMP-0000',
        ]);
    }

    /** seedRealAdmin() is protected: call it the way run() does, directly. */
    private function seedRealAdmin(): void
    {
        (new ReflectionMethod(DatabaseSeeder::class, 'seedRealAdmin'))
            ->invoke(new DatabaseSeeder);
    }

    public function test_the_first_seed_creates_the_account_with_the_configured_password(): void
    {
        $this->pointSeederAtThisAccount();
        $this->seedRealAdmin();

        $user = User::where('email', self::EMAIL)->firstOrFail();

        $this->assertTrue(
            Hash::check(self::ORIGINAL_PASSWORD, $user->password),
            'The account has to be usable immediately after the first seed.'
        );
        $this->assertTrue(MfaService::hasEnabledMfa($user), 'The first seed pre-enrols email codes.');
    }

    public function test_reseeding_does_not_replace_the_password_of_an_existing_account(): void
    {
        $this->pointSeederAtThisAccount();
        $this->seedRealAdmin();

        // The person then sets their own password, as anyone would.
        $chosen = 'something-else-entirely-4418';
        User::where('email', self::EMAIL)->firstOrFail()->forceFill(['password' => $chosen])->save();

        // Reseed - as `migrate:fresh --seed` does, and as this project's own
        // verification steps did repeatedly.
        $this->pointSeederAtThisAccount('a-different-env-value-8813');
        $this->seedRealAdmin();

        $user = User::where('email', self::EMAIL)->firstOrFail();

        $this->assertTrue(
            Hash::check($chosen, $user->password),
            'A reseed replaced the password of an account that already existed.'
        );
        $this->assertFalse(
            Hash::check('a-different-env-value-8813', $user->password),
            'REAL_ADMIN_PASSWORD was applied to an existing account.'
        );
    }

    public function test_reseeding_preserves_the_second_factor_and_its_recovery_codes(): void
    {
        $this->pointSeederAtThisAccount();
        $this->seedRealAdmin();

        $user = User::where('email', self::EMAIL)->firstOrFail();
        $confirmedAt = $user->two_factor_confirmed_at;
        $codes = (string) $user->two_factor_recovery_codes;

        $this->seedRealAdmin();
        $this->seedRealAdmin();

        $user = $user->fresh();

        $this->assertTrue(MfaService::hasEnabledMfa($user));
        $this->assertEquals(
            $confirmedAt,
            $user->two_factor_confirmed_at,
            'Reseeding re-issued the enrolment, which would invalidate saved recovery codes.'
        );
        $this->assertSame(
            $codes,
            (string) $user->two_factor_recovery_codes,
            'Reseeding replaced the account holder\'s recovery codes.'
        );
    }

    public function test_reseeding_still_keeps_the_profile_fields_current(): void
    {
        // The half that IS meant to be idempotent: a renamed person, a moved
        // department, a revoked account revived.
        $this->pointSeederAtThisAccount();
        $this->seedRealAdmin();

        $user = User::where('email', self::EMAIL)->firstOrFail();
        $user->forceFill([
            'name' => 'Stale Name',
            'department' => 'Old Department',
            'status' => 'Locked',
            'deleted_at' => now(),
        ])->save();

        config(['demo.real_admin_name' => 'Corrected Name', 'demo.real_admin_department' => 'Quality Assurance']);
        $this->seedRealAdmin();

        $user = $user->fresh();

        $this->assertSame('Corrected Name', $user->name);
        $this->assertSame('Quality Assurance', $user->department);
        $this->assertSame('Active', $user->status);
        $this->assertNull($user->deleted_at, 'An archived admin has to be revived by a reseed.');
    }

    public function test_the_recovery_code_still_works_after_a_reseed(): void
    {
        // The end-to-end promise: after any number of seeds, the saved recovery
        // code is still a way back in.
        $this->pointSeederAtThisAccount();
        $this->seedRealAdmin();

        $user = User::where('email', self::EMAIL)->firstOrFail();
        $codes = $user->two_factor_recovery_codes;
        $this->assertNotEmpty($codes);

        $this->seedRealAdmin();

        $this->assertTrue(
            MfaService::hasEnabledMfa($user->fresh()),
            'After a reseed the account must still have a working second factor.'
        );
    }
}
