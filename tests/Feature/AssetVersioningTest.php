<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Static assets must be versioned.
 *
 * The domain sits behind Cloudflare with a four-hour browser cache TTL on CSS
 * and JS, and those files were referenced by an unversioned asset() URL. After a
 * deploy the edge kept serving the previous release's stylesheet while the HTML
 * updated immediately, so the login page rendered the new markup against the old
 * CSS: no two-column split, the compact brand showing inside the card it was
 * designed to hide. It looked like the deploy had broken the design.
 *
 * Confirmed against the live site rather than inferred: the served auth.css was
 * 3904 bytes with no .auth-split rule at all, against 6109 in the repo, with
 * CF-Cache-Status: HIT and Age: 2120.
 *
 * Two halves. vasset() must put a version on URLs that exist, and no view may
 * quietly go back to asset() for something under public/assets — that is the
 * regression, and it would be silent.
 */
class AssetVersioningTest extends TestCase
{
    use RefreshDatabase;

    public function test_vasset_appends_the_file_modification_time(): void
    {
        $url = vasset('assets/css/app.css');

        $this->assertStringContainsString('/assets/css/app.css?v=', $url);
        $this->assertStringContainsString(
            (string) filemtime(public_path('assets/css/app.css')),
            $url
        );
    }

    /**
     * A missing asset must still produce a URL. A 500 while rendering the
     * layout because a stylesheet was renamed would turn a cosmetic problem into
     * an outage.
     */
    public function test_vasset_falls_back_for_a_file_that_does_not_exist(): void
    {
        $url = vasset('assets/css/definitely-not-here.css');

        $this->assertStringContainsString('/assets/css/definitely-not-here.css', $url);
        $this->assertStringNotContainsString('?v=', $url);
    }

    /**
     * The version must track the file, not the request: a stable URL between
     * deploys is what keeps the cache useful in the first place.
     */
    public function test_the_version_is_stable_across_calls(): void
    {
        $this->assertSame(vasset('assets/css/auth.css'), vasset('assets/css/auth.css'));
    }

    public function test_a_rendered_page_requests_only_versioned_stylesheets(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => 'System Administrator', 'status' => 'Active'])->save();

        $html = $this->actingAs($user->refresh())
            ->get(route('emr.patient-registry'))
            ->assertOk()
            ->getContent();

        // The page-specific stylesheet is the one a redeploy most often leaves
        // stale, because it is referenced from the view rather than the layout.
        $this->assertMatchesRegularExpression(
            '#/assets/css/pages/patient-registry\.css\?v=\d+#',
            $html,
            'Page CSS must be requested with a cache-busting version.'
        );

        // Every asset reference must be versioned, not just the one asserted
        // above. Counting both and comparing is clearer than a negative pattern,
        // which has to reason about where the quote falls.
        preg_match_all('#/assets/(?:css|js|img)/#', $html, $total);
        preg_match_all('#/assets/(?:css|js|img)/[^\'"?]*\?v=\d+#', $html, $versioned);

        $this->assertGreaterThan(0, count($total[0]), 'The page should reference some assets.');
        $this->assertCount(
            count($total[0]),
            $versioned[0],
            'Unversioned asset references: '.implode(', ', array_diff($total[0], $versioned[0]))
        );
    }

    /**
     * The sweep that introduced @vasset was mechanical, so this is the guard that
     * keeps it mechanical: a new view using plain asset() for something under
     * public/assets reintroduces the original bug silently.
     */
    public function test_no_view_references_public_assets_without_a_version(): void
    {
        $offenders = [];

        $directory = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator(resource_path('views'))
        );

        foreach ($directory as $file) {
            if ($file->getExtension() !== 'blade.php') {
                continue;
            }

            $contents = file_get_contents($file->getPathname());

            // (?<![\w@]) so that neither vasset() nor an existing @vasset matches.
            if (preg_match_all('/(?<![\w@])asset\(\s*[\'"](assets\/[^\'"]+)[\'"]\s*\)/', $contents, $matches)) {
                foreach ($matches[1] as $path) {
                    $offenders[] = $file->getFilename().' -> '.$path;
                }
            }
        }

        $this->assertSame(
            [],
            $offenders,
            "These views use asset() for public/assets and would be cached stale:\n".implode("\n", $offenders)
        );
    }
}
