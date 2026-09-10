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
        // No white text left that would vanish on dark surfaces.
        $leftovers = 0;
        foreach (glob(base_path('public/assets/css/{pages,layout,components}/*.css'), GLOB_BRACE) as $file) {
            $leftovers += preg_match_all('/color\s*:\s*var\(--white\)/', (string) file_get_contents($file));
        }
        $this->assertSame(0, $leftovers);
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
        // Actions cells vertically center 30px buttons with row text.
        foreach (['pages/patient-registry.css', 'pages/admission-history.css'] as $file) {
            $page = (string) file_get_contents($cssDir . '/' . $file);
            $this->assertMatchesRegularExpression('/td\.row-actions\s*\{[^}]*align-items:\s*center/s', $page, "Unaligned actions in {$file}");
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
