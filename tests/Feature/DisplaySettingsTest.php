<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Services\AppearanceSettings;
use App\Services\LocaleSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * System Settings > Appearance + Localization wiring: saved preferences
 * must actually surface in the layout, locale handling, and formatting.
 */
class DisplaySettingsTest extends TestCase
{
    use RefreshDatabase;

    private function makeAdmin()
    {
        $user = \App\Models\User::factory()->create();
        $user->forceFill(['role' => 'System Administrator', 'status' => 'Active'])->save();

        return $user->refresh();
    }

    private function set(string $key, string $value, string $group = 'appearance'): void
    {
        Setting::updateOrCreate(['setting_key' => $key], ['setting_value' => $value, 'group' => $group]);
        AppearanceSettings::flushCache();
        LocaleSettings::flushCache();
    }

    public function test_accent_color_overrides_css_variables_in_layout(): void
    {
        $admin = $this->makeAdmin();
        $this->set('accent_color', '#2563EB');

        $response = $this->actingAs($admin)->get(route('dashboard'));
        $response->assertOk();
        $response->assertSee('--primary:#2563EB', false);
        $response->assertSee('ss-appearance-vars', false);
    }

    public function test_dark_theme_sets_data_attribute(): void
    {
        $admin = $this->makeAdmin();
        $this->set('interface_theme', 'Dark');

        $this->actingAs($admin)->get(route('dashboard'))->assertSee('data-theme="dark"', false);
    }

    public function test_dark_theme_remaps_surfaces_not_text(): void
    {
        $css = (string) file_get_contents(base_path('public/assets/css/variables.css'));
        // One token flip themes every module card (all use background:var(--white)).
        $this->assertMatchesRegularExpression('/html\[data-theme="dark"\]\s*\{[^}]*--white:\s*#1E293B/s', $css);
        // No white *text* left that would vanish on dark surfaces.
        //
        // The leading (?:^|[;{\s]) anchor matters: the previous pattern was
        // `/color\s*:\s*var\(--white\)/`, which is unanchored and therefore also
        // matches the tail of `background-color:var(--white)` — flagging a
        // legitimate dark-mode-safe *background* as leftover white text. The
        // only occurrence in the tree was appointments.css:343, a form-control
        // background that flips correctly via the --white token.
        $leftovers = 0;
        foreach (glob(base_path('public/assets/css/{pages,layout,components}/*.css'), GLOB_BRACE) as $file) {
            $leftovers += preg_match_all('/(?:^|[;{\s])color\s*:\s*var\(--white\)/m', (string) file_get_contents($file));
        }
        $this->assertSame(0, $leftovers, 'A color:var(--white) declaration would be invisible on a dark surface.');

        // The background case is legitimate, so guard against over-correcting
        // and deleting it: --white is defined per theme and flips correctly.
        $appointments = (string) file_get_contents(base_path('public/assets/css/pages/appointments.css'));
        $this->assertMatchesRegularExpression(
            '/(?:^|[;{\s])background-color\s*:\s*var\(--white\)/m',
            $appointments,
            'The form-control background is token-driven and must keep using --white.'
        );
    }

    public function test_dark_selected_rows_and_note_surfaces_are_covered(): void
    {
        $vars = (string) file_get_contents(base_path('public/assets/css/variables.css'));
        // One token drives every selected/active table row + note boxes.
        $this->assertMatchesRegularExpression('/html\[data-theme="dark"\]\s*\{[^}]*--success-bg-tint:/s', $vars);
        $this->assertMatchesRegularExpression('/html\[data-theme="dark"\]\s*\{[^}]*--notes-bg:/s', $vars);
        // Selected rows must use the token, never a hardcoded surface.
        foreach (['pages/approved-claims.css', 'pages/prescriptions.css', 'pages/patient-registry.css'] as $file) {
            $page = (string) file_get_contents(base_path('public/assets/css/' . $file));
            $this->assertDoesNotMatchRegularExpression('/tr\.selected\s*\{\s*background:\s*#(fff|FFF|FFFFFF)/', $page);
            $this->assertDoesNotMatchRegularExpression('/\.rx-row\.active\s*\{\s*background:\s*#(fff|FFF|FFFFFF)/', $page);
        }
    }

    public function test_dark_tables_modals_and_actions_are_covered(): void
    {
        $cssDir = base_path('public/assets/css');
        $vars = (string) file_get_contents($cssDir . '/variables.css');
        // Dark shell: modals, dropdowns, table vars, close button, borders.
        foreach (['--bs-modal-bg', '--bs-dropdown-bg', '--bs-table-bg', '.btn-close', '--border-navbar: #334155', 'color-scheme: dark'] as $needle) {
            $this->assertStringContainsString($needle, $vars, "Missing dark rule: {$needle}");
        }
        // Selected-row mint glow is neutralized in dark.
        $this->assertStringContainsString('tr.row-selected', $vars);
        // Actions cells are plain table cells with an inner flex wrapper
        // (flex directly on a td breaks row borders/backgrounds).
        foreach (['pages/patient-registry.css', 'pages/admission-history.css'] as $file) {
            $page = (string) file_get_contents($cssDir . '/' . $file);
            $this->assertDoesNotMatchRegularExpression('/td\.row-actions\s*\{/', $page, "Flex on td in {$file}");
            $this->assertMatchesRegularExpression('/\.row-actions\s*\{[^}]*align-items:\s*center/s', $page, "Unaligned actions in {$file}");
            $this->assertMatchesRegularExpression('/tr\.row-selected\s*>\s*td\s*\{/', $page, "Selected cells not painted in {$file}");
        }
        foreach (['partials/patient-table.blade.php', 'partials/admission-table.blade.php'] as $partial) {
            $blade = (string) file_get_contents(base_path('resources/views/pages/emr/' . $partial));
            $this->assertStringContainsString('row-actions-cell', $blade, "Missing actions cell in {$partial}");
        }
        // Lab/prescription eye buttons center the icon like other row buttons.
        foreach (['pages/laboratory-results.css', 'pages/prescriptions.css'] as $file) {
            $page = (string) file_get_contents($cssDir . '/' . $file);
            $this->assertMatchesRegularExpression('/\.lab-action-btn\s*\{[^}]*inline-flex/s', $page, "Uncentered action in {$file}");
        }
    }

    public function test_collapsed_sidebar_and_compact_density_surface_in_layout(): void
    {
        $admin = $this->makeAdmin();
        $this->set('sidebar_style', 'Collapsed by default');
        $this->set('table_density', 'Compact');

        $response = $this->actingAs($admin)->get(route('dashboard'));
        $response->assertSee('HIMS_SIDEBAR_DEFAULT', false);
        $response->assertSee('collapsed', false);
        $response->assertSee('table-compact', false);
    }

    public function test_middleware_applies_timezone_and_locale(): void
    {
        $admin = $this->makeAdmin();
        $this->set('timezone', 'UTC', 'localization');
        $this->set('system_language', 'Filipino', 'localization');
        $this->set('first_day_of_week', 'Monday', 'localization');

        $this->actingAs($admin)->get(route('dashboard'))->assertOk();
        $this->assertSame('UTC', config('app.timezone'));
        $this->assertSame('fil', app()->getLocale());
        // 2026-05-31 is a Sunday: Monday-start weeks begin 05-25, Sunday-start 05-31.
        $this->assertSame('2026-05-25', \App\Services\LocaleSettings::startOfWeek('2026-05-31')->toDateString());
    }

    public function test_money_and_date_helpers_follow_settings(): void
    {
        $this->set('currency', 'EUR (€)', 'localization');
        $this->set('number_format', '1.234,56', 'localization');
        $this->set('date_format', 'DD/MM/YYYY', 'localization');
        $this->set('time_format', '24 Hour', 'localization');

        $this->assertSame('€1.234,56', LocaleSettings::money(1234.56));
        $this->assertSame('31/05/2026', LocaleSettings::formatDate('2026-05-31'));
        $this->assertSame('14:30', LocaleSettings::formatTime('2026-05-31 14:30:00'));
        $this->assertSame('₱9,999.00', (function () {
            LocaleSettings::flushCache();
            Setting::updateOrCreate(['setting_key' => 'currency'], ['setting_value' => 'PHP (₱)', 'group' => 'localization']);
            Setting::updateOrCreate(['setting_key' => 'number_format'], ['setting_value' => '1,234.56', 'group' => 'localization']);
            LocaleSettings::flushCache();

            return LocaleSettings::money(9999);
        })());
    }
}
