<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

/**
 * Why the login form kept answering "429 Too Many Requests".
 *
 * Every auth POST carried `throttle:5,1`. For a guest, Laravel keys that
 * middleware on the IP alone (ThrottleRequests::resolveRequestSignature falls
 * back to the route domain + IP) and it counts *every* request, not just
 * failures. This is a hospital: the workstations sit behind one gateway, so
 * every login, MFA verification and password reset in the building shares a
 * single bucket. Six staff signing on during the same minute - a shift change -
 * and the sixth was answered with a bare 429 page, with no explanation and no
 * countdown, before the code ever reached the application's own limiters.
 *
 * The application already limits credential guessing properly and says so in
 * words a person can act on:
 *
 *   LoginRequest             email + IP, max_login_attempts, auth.throttle
 *   MfaChallengeController   pending user + IP, 5 per 5 minutes
 *   EmailOtpService          one active code per user per minute
 *
 * Those are the real protections. The middleware's job is only to stop a script
 * hammering the endpoints, so it has to be loose enough to survive a shared IP.
 */
class AuthRateLimitTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $email = 'nurse@citycare.hospital.com'): User
    {
        $user = User::factory()->create(['email' => $email]);
        $user->forceFill(['role' => 'Billing Officer', 'status' => 'Active'])->save();

        return $user->refresh();
    }

    public function test_a_shared_ip_does_not_lock_out_staff_signing_on_together(): void
    {
        // Six different people, one hospital IP, inside the same minute. Each has
        // their own account, so no account-level limit is legitimately reached.
        foreach (range(1, 6) as $n) {
            $this->post(route('login'), [
                'email' => "staff{$n}@citycare.hospital.com",
                'password' => 'wrong-password',
            ])->assertStatus(302)->assertDontSee('Too Many Requests');
        }

        // Not one of them was met with a 429.
        $this->assertFalse(
            $this->isRateLimited('login-flood|127.0.0.1'),
            'The auth flood guard is keyed so tightly that one hospital IP locks out every account behind it.'
        );
    }

    public function test_repeated_failed_logins_for_one_account_still_lock_it_out(): void
    {
        $user = $this->user();

        $max = (int) (Setting::where('setting_key', 'max_login_attempts')->value('setting_value') ?? 5);

        for ($i = 1; $i <= $max; $i++) {
            $this->post(route('login'), ['email' => $user->email, 'password' => 'wrong-password']);
        }

        // The account-level limiter is the one that must still bite, and it must
        // say so rather than showing an error page.
        $response = $this->post(route('login'), ['email' => $user->email, 'password' => 'wrong-password']);

        $response->assertSessionHasErrors('email');

        $message = session('errors')->getBag('default')->first('email');

        $this->assertStringContainsString(
            'seconds',
            $message,
            'A locked-out account must be told how long to wait, not shown a 429 page.'
        );
    }

    public function test_mfa_verification_by_several_people_at_once_is_not_a_429(): void
    {
        foreach (range(1, 6) as $n) {
            $user = $this->user("mfa{$n}@citycare.hospital.com");
            $user->forceFill([
                'mfa_method' => 'email',
                'two_factor_confirmed_at' => now(),
            ])->save();

            $this->withSession(['mfa:pending_user_id' => $user->id])
                ->from(route('mfa.challenge'))
                ->post(route('mfa.challenge.verify'), ['code' => '000000'])
                ->assertStatus(302)
                ->assertDontSee('Too Many Requests');
        }
    }

    public function test_password_resets_from_one_ip_do_not_exhaust_the_others(): void
    {
        foreach (range(1, 6) as $n) {
            $this->post(route('password.request'), ['email' => "reset{$n}@citycare.hospital.com"])
                ->assertStatus(302)
                ->assertDontSee('Too Many Requests');
        }
    }

    public function test_the_flood_guard_still_stops_a_script(): void
    {
        // Loosening the guard must not remove it. 30 per minute is the budget;
        // the 31st request for the same IP is refused whatever it is.
        for ($i = 1; $i <= 30; $i++) {
            $this->post(route('login'), [
                'email' => "flood{$i}@citycare.hospital.com",
                'password' => 'wrong-password',
            ])->assertStatus(302);
        }

        $this->post(route('login'), [
            'email' => 'one-too-many@citycare.hospital.com',
            'password' => 'wrong-password',
        ])->assertStatus(429);
    }

    public function test_repeated_reset_links_for_one_account_are_capped(): void
    {
        $user = $this->user('forgetful@citycare.hospital.com');

        // The framework's own gate refuses a second link within 60 seconds
        // (password_reset_tokens.recentlyCreatedToken), which is a shorter,
        // separate protection. Clearing the token between attempts simulates
        // that minute passing, so what is under test here is the longer-horizon
        // cap this controller adds.
        $sent = 0;

        for ($i = 1; $i <= 3; $i++) {
            $response = $this->post(route('password.request'), ['email' => $user->email]);
            DB::table('password_reset_tokens')->delete();

            if ($response->isRedirect() && ! $response->isRedirect(route('password.request'))) {
                $sent++;
            }
        }

        $this->assertSame(3, $sent, 'The first three reset links should go out.');

        $this->post(route('password.request'), ['email' => $user->email])
            ->assertSessionHasErrors('email');

        $message = session('errors')->getBag('default')->first('email');

        $this->assertStringContainsString(
            'Too many reset links',
            $message,
            'Sending reset mail must stay capped, and the cap must be explained.'
        );
    }

    private function isRateLimited(string $key): bool
    {
        return RateLimiter::tooManyAttempts($key, 30);
    }
}
