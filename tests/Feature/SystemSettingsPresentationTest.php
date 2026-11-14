<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The System Settings page is the one screen an administrator reconfigures the
 * whole system from, so its controls have to render as the controls they are.
 *
 * Two defects, both visible on the User & Security tab:
 *
 * 1. One switch out of thirty-seven was built without its slider track. Its
 *    caption - "No password fallback" - went inside the 38px switch box, where
 *    it wrapped onto three lines and over the explanatory text beneath. A
 *    caption has to be a sibling of the switch, not a child.
 *
 * 2. The grid forced its LAST card to span both columns. That was written for
 *    three cards and misfired at four: the third sat alone with an empty cell
 *    beside it and the fourth stretched underneath both.
 *
 * Plus the vertical rhythm: .ss-hint and .ss-form-field had no rules at all, so
 * a hint paragraph rendered at body size directly against the next field's
 * label and read as text sitting on top of text.
 */
class SystemSettingsPresentationTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => 'System Administrator', 'status' => 'Active'])->save();

        return $user->refresh();
    }

    private function settingsHtml(): string
    {
        return $this->actingAs($this->admin())
            ->get(route('admin.system-settings'))
            ->assertOk()
            ->getContent();
    }

    private function stylesheet(): string
    {
        return (string) file_get_contents(base_path('public/assets/css/pages/system-settings.css'));
    }

    public function test_every_switch_contains_only_its_slider_track(): void
    {
        $html = $this->settingsHtml();

        preg_match_all('/<label class="ss-switch">(.*?)<\/label>/s', $html, $matches);

        $this->assertGreaterThan(20, count($matches[1]), 'Expected the settings page to render many switches.');

        foreach ($matches[1] as $index => $inner) {
            $this->assertMatchesRegularExpression(
                '/<span class="ss-slider"><\/span>/',
                $inner,
                "Switch #{$index} has no slider track: ".trim($inner)
            );

            // Nothing but the input and the track may sit inside the box.
            $this->assertDoesNotMatchRegularExpression(
                '/<span(?![^>]*ss-slider)[^>]*>\s*\S/',
                $inner,
                "Switch #{$index} puts a caption inside the 38px switch box, where it wraps over whatever follows."
            );
        }
    }

    public function test_a_switch_caption_is_rendered_beside_the_switch(): void
    {
        $html = $this->settingsHtml();

        $this->assertStringContainsString(
            'ss-switch-row',
            $html,
            'A switch with a caption needs a row to sit in.'
        );
        // Whitespace-tolerant: the blade indents the input across lines, and
        // matching on that formatting would make the test about indentation.
        $normalised = (string) preg_replace('/>\s+</', '><', $html);

        $this->assertStringContainsString(
            '<div class="ss-switch-row"><label class="ss-switch">',
            $normalised,
            'The switch and its caption need a row to sit in.'
        );
        $this->assertStringContainsString(
            '<span class="ss-slider"></span></label><span>No password fallback</span>',
            $normalised,
            'The step-up caption must follow the switch as a sibling, not sit inside it.'
        );
    }

    public function test_the_security_grid_does_not_leave_an_empty_cell(): void
    {
        $css = $this->stylesheet();

        $this->assertStringNotContainsString(
            '.ss-panel-grid.ss-security-grid .ss-panel-card:last-child',
            $css,
            'Auto-spanning the last card leaves a hole beside the third card when there are four.'
        );

        $this->assertStringContainsString('.ss-panel-card.ss-full', $css, 'A card that needs the width should be able to ask.');

        // Four cards in a two-column grid: equal heights, so a short card does
        // not end 350px above its neighbour and read as a layout hole.
        $this->assertMatchesRegularExpression(
            '/\.ss-panel-grid\.ss-security-grid\s*\{[^}]*align-items:\s*stretch/s',
            $css
        );
    }

    public function test_fields_and_hints_have_vertical_rhythm(): void
    {
        $css = $this->stylesheet();

        $this->assertMatchesRegularExpression(
            '/\.ss-form-field\s*\{[^}]*flex-direction:\s*column[^}]*gap:/s',
            $css,
            'Label, control and hint need to be a spaced column, not a bare stack.'
        );

        $this->assertMatchesRegularExpression(
            '/\.ss-hint\s*\{[^}]*font-size:\s*11\.5px/s',
            $css,
            'A hint is body-size text at body colour unless it is styled.'
        );
    }

    public function test_the_password_policy_card_is_bounded_like_the_other_single_focus_cards(): void
    {
        $html = $this->settingsHtml();

        $this->assertMatchesRegularExpression(
            '/ss-panel-card ss-constrained[^>]*>\s*<h4>Password Policy<\/h4>/',
            $html,
            'Password Policy is a single-focus panel and should use the same width as Roles & Permissions.'
        );
    }

    public function test_four_fields_share_one_row_without_orphaning_the_last(): void
    {
        $css = $this->stylesheet();
        $html = $this->settingsHtml();

        $this->assertStringContainsString('ss-form-grid four-up', $html);
        $this->assertMatchesRegularExpression(
            '/\.ss-form-grid\.four-up\s*\{[^}]*repeat\(4,/s',
            $css,
            'An explicit column count stops the fourth field being orphaned on its own row.'
        );

        // And it has to fold rather than squeeze.
        $this->assertMatchesRegularExpression(
            '/@media \(max-width:1400px\)\s*\{\s*\.ss-form-grid\.four-up\s*\{[^}]*repeat\(2,/s',
            $css
        );
        $this->assertMatchesRegularExpression(
            '/@media \(max-width:768px\)\s*\{\s*\.ss-form-grid,\s*\.ss-form-grid\.four-up/s',
            $css
        );
    }
}
