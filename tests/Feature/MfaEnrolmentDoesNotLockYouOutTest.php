<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\MfaService;
use App\Services\TotpService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Enabling MFA must never lock the person who enabled it out of the system.
 *
 * The worry is reasonable and the failure would be severe: an account that
 * cannot sign back in needs a database edit or an administrator to fix it by
 * hand. So this pins the whole round trip rather than any single step -
 * enrol over HTTP exactly as the Security tab does it, sign out, sign back in,
 * complete the challenge, and land on the dashboard.
 *
 * It also pins the underlying fact that makes it safe: enrolment does not
 * touch the credential. The stored hash is compared byte for byte before and
 * after, so "enrolment re-hashed the password" cannot creep in unnoticed -
 * that failure would present as "These credentials do not match our records"
 * on every subsequent login, with a password that was correct a moment before.
 */
class MfaEnrolmentDoesNotLockYouOutTest extends TestCase
{
    use RefreshDatabase;

    private function account(string $email): User
    {
        $user = User::factory()->create(['email' => $email]);
        $user->forceFill(['role' => 'Billing Officer', 'status' => 'Active', 'password' => 'password'])->save();

        return $user->refresh();
    }

    /** Enrol an authenticator app through the real HTTP enrollment flow. */
    private function enrolTotpOverHttp(User $user): string
    {
        $this->actingAs($user)
            ->post(route('mfa.setup.totp'))
            ->assertRedirect(route('profile.edit', ['tab' => 'security']));

        $secret = session('mfa:totp_secret');
        $this->assertIsString($secret);
        $this->assertNotSame('', $secret, 'No pending TOTP secret was issued.');

        $this->actingAs($user)
            ->post(route('mfa.setup.totp.confirm'), ['code' => TotpService::currentCode($secret)])
            ->assertSessionHasNoErrors();

        return $secret;
    }

    public function test_enrolling_an_authenticator_does_not_change_the_password(): void
    {
        $user = $this->account('enrol-hash@hospital.com');

        $before = (string) $user->password;
        $this->assertTrue(Hash::check('password', $before), 'Fixture is wrong: the seeded password should verify.');

        $this->enrolTotpOverHttp($user);

        $after = (string) $user->fresh()->password;

        // Byte-identical. A re-hash here would double-hash the credential and
        // lock the account out of every future login.
        $this->assertSame($before, $after, 'MFA enrolment rewrote the stored password.');
        $this->assertTrue(Hash::check('password', $after), 'The password stopped verifying after enrolment.');
    }

    public function test_an_authenticator_user_can_sign_back_in_and_pass_the_challenge(): void
    {
        $user = $this->account('enrol-round-trip@hospital.com');
        $secret = $this->enrolTotpOverHttp($user);
        $this->assertTrue(MfaService::hasEnabledMfa($user->fresh()));

        $this->post(route('logout'));

        // The password step must succeed and hand off to the MFA challenge -
        // not reject the credentials.
        $response = $this->post(route('login'), ['email' => 'enrol-round-trip@hospital.com', 'password' => 'password']);

        $response->assertRedirect(route('mfa.challenge'));
        $response->assertSessionHasNoErrors();
        $this->assertFalse(auth()->check(), 'The password step authenticated the user instead of parking them at the challenge.');
        $this->assertSame($user->id, session('mfa:pending_user_id'));

        // ...and the challenge completes into a real session.
        $this->post(route('mfa.challenge.verify'), ['code' => TotpService::currentCode($secret)])
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user->fresh());
        $this->get(route('dashboard'))->assertOk();
    }

    public function test_an_email_code_user_can_sign_back_in(): void
    {
        $user = $this->account('enrol-email@hospital.com');
        MfaService::enableEmail($user);

        $this->post(route('logout'));

        $this->post(route('login'), ['email' => 'enrol-email@hospital.com', 'password' => 'password'])
            ->assertRedirect(route('mfa.challenge'))
            ->assertSessionHasNoErrors();

        $this->get(route('mfa.challenge'))->assertOk();
    }

    public function test_a_wrong_password_still_says_so(): void
    {
        // The counterpart to all of the above: the fix for the archived-account
        // message must not swallow the ordinary wrong-password case, or a real
        // credential problem would start reporting an archived account.
        $user = $this->account('enrol-wrong@hospital.com');
        MfaService::enableTotp($user, TotpService::generateSecret());

        $this->post(route('login'), ['email' => 'enrol-wrong@hospital.com', 'password' => 'not-the-password'])
            ->assertSessionHasErrors('email');

        $this->assertStringContainsString(
            'do not match',
            (string) session('errors')->getBag('default')->first('email')
        );
    }

    public function test_an_archived_account_is_told_that_instead_of_a_wrong_password(): void
    {
        // User soft-deletes, so the auth provider cannot retrieve the row and
        // Auth::attempt() returns false. That used to be reported as "These
        // credentials do not match our records" - which is false, and sends the
        // user to reset a password that was always correct.
        $admin = User::factory()->create();
        $admin->forceFill(['role' => 'System Administrator', 'status' => 'Active', 'password' => 'password'])->save();

        $user = $this->account('archived@hospital.com');

        $this->actingAs($admin->refresh())
            ->post(route('admin.users.archive', $user), ['password' => 'password', 'reason' => 'Left the ward'])
            ->assertSessionHasNoErrors();

        $this->assertTrue($user->fresh()->trashed());

        $this->flushSession();
        $this->app['auth']->forgetGuards();

        $this->post(route('login'), ['email' => 'archived@hospital.com', 'password' => 'password'])
            ->assertSessionHasErrors('email');

        $message = (string) session('errors')->getBag('default')->first('email');

        $this->assertStringContainsString('archived', $message);
        $this->assertStringNotContainsString('do not match', $message);
    }

    public function test_the_archived_hint_needs_the_right_password(): void
    {
        // Otherwise the message is an account-enumeration oracle: anyone could
        // discover which addresses have accounts by watching for it.
        $admin = User::factory()->create();
        $admin->forceFill(['role' => 'System Administrator', 'status' => 'Active', 'password' => 'password'])->save();

        $user = $this->account('enumeration@hospital.com');

        $this->actingAs($admin->refresh())
            ->post(route('admin.users.archive', $user), ['password' => 'password', 'reason' => 'Left the ward']);

        $this->flushSession();
        $this->app['auth']->forgetGuards();

        $this->post(route('login'), ['email' => 'enumeration@hospital.com', 'password' => 'wrong-guess'])
            ->assertSessionHasErrors('email');

        $this->assertStringNotContainsString(
            'archived',
            (string) session('errors')->getBag('default')->first('email'),
            'The archived hint must not be revealed before the password is verified.'
        );
    }
}
