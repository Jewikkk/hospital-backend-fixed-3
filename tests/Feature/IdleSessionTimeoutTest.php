<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Three minutes by default, everywhere, and the cards that hold the setting
 * have to be able to say so.
 *
 * The idle timeout was a 30-minute default on shared ward workstations: long
 * enough to walk away from a keyboard and come back to somebody else's chart.
 * The panel-approved default is now three minutes; two minutes remains
 * selectable for stricter sites.
 */
class IdleSessionTimeoutTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => 'System Administrator', 'status' => 'Active'])->save();

        return $user->refresh();
    }

    private function source(string $path): string
    {
        return (string) file_get_contents(base_path($path));
    }

    public function test_the_seeded_default_is_three_minutes(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(
            '3',
            Setting::where('setting_key', 'idle_session_timeout')->value('setting_value'),
            'A fresh install must not start with a 30-minute idle window on a shared workstation.'
        );
    }

    public function test_the_middleware_uses_the_shared_security_default(): void
    {
        // A fresh database has no settings table content yet, so this is the
        // value that applies before anyone configures anything.
        $source = $this->source('app/Http/Middleware/EnsureSessionTimeout.php');

        $this->assertStringContainsString('SecuritySettings::idleSessionTimeoutMinutes()', $source);
        $this->assertStringNotContainsString(
            "idle_session_timeout')->value('setting_value') ?? 30",
            $source,
            'The no-configuration fallback must be the safe short window.'
        );
    }

    public function test_the_controller_accepts_three_minutes(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->post(route('admin.system-settings.store'), [
                'system_name' => 'HIMS',
                'system_short_name' => 'HIMS',
                'hospital_name' => 'City Care General Hospital',
                'idle_session_timeout' => '3',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame(
            '3',
            Setting::where('setting_key', 'idle_session_timeout')->value('setting_value')
        );
        $this->assertSame(
            '3',
            Setting::where('setting_key', 'session_timeout')->value('setting_value'),
            'The General-tab mirror must not disagree with the enforced idle timeout.'
        );
    }

    public function test_the_form_offers_three_minutes(): void
    {
        $html = $this->actingAs($this->admin())
            ->get(route('admin.system-settings'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('name="idle_session_timeout"', $html);
        $this->assertMatchesRegularExpression(
            '/<option value="3"[^>]*>\s*3 Minutes/',
            $html,
            'The panel-approved default has to be selectable.'
        );
    }

    public function test_the_user_and_security_tab_does_not_leave_a_hole_in_its_grid(): void
    {
        $css = $this->source('public/assets/css/pages/system-settings.css');

        // Four cards in a 1fr 1fr grid pair up. Forcing the last one to span
        // both columns was written for three and, at four, put the third card
        // alone beside an empty cell.
        $this->assertStringNotContainsString(
            '.ss-panel-grid.ss-security-grid .ss-panel-card:last-child',
            $css,
            'Auto-spanning the last card leaves an empty grid cell when the card count is even.'
        );
        $this->assertStringContainsString('.ss-panel-card.ss-full', $css);

        // The hint under a control had no rule at all, which is why explanatory
        // paragraphs ran into the next field's label on this tab.
        $this->assertMatchesRegularExpression('/\.ss-hint\s*\{[^}]*font-size/s', $css);

        // And the field itself had none, so nothing separated label, control
        // and hint.
        $this->assertMatchesRegularExpression(
            '/\.ss-form-field\s*\{[^}]*flex-direction:\s*column/s',
            $css
        );
    }

    public function test_an_idle_session_is_ended_after_the_configured_window(): void
    {
        $admin = $this->admin();
        Setting::updateOrCreate(['setting_key' => 'idle_session_timeout'], ['setting_value' => '3']);

        // Seeded rather than travelled: EnsureSessionTimeout compares against
        // PHP's time(), which no test clock moves, so this is the only way to
        // put real silence between two requests.
        //
        // Two minutes in, the session survives.
        $this->actingAs($admin)
            ->withSession(['last_activity' => time() - 120])
            ->get(route('dashboard'))
            ->assertOk();
        $this->assertAuthenticatedAs($admin);

        // Four minutes in, it does not. That is the configured window being
        // honoured rather than a number hardcoded somewhere.
        $this->withSession(['last_activity' => time() - 240])
            ->get(route('dashboard'))
            ->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_the_window_is_read_from_the_setting_not_a_constant(): void
    {
        $admin = $this->admin();

        // Thirty minutes configured: three minutes of silence must NOT log out.
        // If it does, the setting is decorative.
        Setting::updateOrCreate(['setting_key' => 'idle_session_timeout'], ['setting_value' => '30']);

        $this->actingAs($admin)
            ->withSession(['last_activity' => time() - 180])
            ->get(route('dashboard'))
            ->assertOk();
        $this->assertAuthenticatedAs($admin);
    }

    public function test_a_background_notification_poll_is_not_activity(): void
    {
        $admin = $this->admin();
        Setting::updateOrCreate(['setting_key' => 'idle_session_timeout'], ['setting_value' => '3']);

        // The bell fetches every 30 seconds from any open tab. Counting that as
        // activity would hold a session open forever on a shared workstation,
        // which makes the idle timeout decorative exactly where it matters.
        $this->actingAs($admin)
            ->withSession(['last_activity' => time() - 600])
            ->getJson(route('notifications.live'))
            ->assertOk();

        $this->assertTrue($this->app['auth']->check(), 'A background poll kept the session alive past its window.');

        // A real request after that silence still ends it, and explains why.
        $this->get(route('dashboard'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }
}
