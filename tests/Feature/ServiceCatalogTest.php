<?php

namespace Tests\Feature;

use App\Models\ServiceCatalog;
use App\Models\User;
use App\Services\ChargeCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The price list has to answer two questions correctly, or automatic charge
 * capture is worse than manual entry.
 *
 * Before this existed there was no price list at all, so the question "what
 * does a CBC cost" had no answer anywhere in the application and every peso on
 * every invoice was typed by a human. The second question matters just as much:
 * a department with no rate of its own must fall back to the catch-all row
 * rather than resolve to nothing, and a lookup with no match must return null
 * so the caller reports a missing price instead of silently billing PHP 0.00.
 */
class ServiceCatalogTest extends TestCase
{
    use RefreshDatabase;

    private function billingUser(): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => 'Billing Officer', 'status' => 'Active'])->save();

        return $user->refresh();
    }

    private function catalog(): ChargeCatalog
    {
        ChargeCatalog::flush();

        return new ChargeCatalog;
    }

    public function test_a_department_specific_rate_beats_the_catch_all(): void
    {
        ServiceCatalog::create([
            'code' => 'ROOM-GENERAL', 'name' => 'Room & Board',
            'category' => ServiceCatalog::CATEGORY_ROOM, 'unit' => 'day',
            'price' => 1800.00, 'department' => '',
        ]);
        ServiceCatalog::create([
            'code' => 'ROOM-SURGERY', 'name' => 'Room & Board',
            'category' => ServiceCatalog::CATEGORY_ROOM, 'unit' => 'day',
            'price' => 2600.00, 'department' => 'Surgery',
        ]);

        $catalog = $this->catalog();

        $this->assertSame(2600.00, $catalog->priceFor(ServiceCatalog::CATEGORY_ROOM, null, 'Surgery'));
        $this->assertSame(1800.00, $catalog->priceFor(ServiceCatalog::CATEGORY_ROOM, null, 'Internal Medicine'));
    }

    public function test_an_unpriced_lookup_returns_null_not_zero(): void
    {
        // This distinction is the whole point: a charge nobody priced has to be
        // visible as unpriced, never quietly added to a bill at PHP 0.00.
        $catalog = $this->catalog();

        $this->assertNull($catalog->priceFor(ServiceCatalog::CATEGORY_LABORATORY, null, null));
        $this->assertNull($catalog->priceFor(ServiceCatalog::CATEGORY_ROOM, null, 'Oncology'));
    }

    public function test_an_inactive_row_is_not_offered_as_a_price(): void
    {
        $row = ServiceCatalog::create([
            'code' => 'LAB-CBC', 'name' => 'Complete Blood Count',
            'category' => ServiceCatalog::CATEGORY_LABORATORY, 'unit' => 'test',
            'price' => 350.00, 'department' => '',
        ]);

        $this->assertSame(350.00, $this->catalog()->priceFor(ServiceCatalog::CATEGORY_LABORATORY));

        $row->update(['active' => false]);

        $this->assertNull($this->catalog()->priceFor(ServiceCatalog::CATEGORY_LABORATORY));
    }

    public function test_prices_resolve_by_the_free_text_name_the_emr_records(): void
    {
        // laboratory_requests.test_type and prescription_items.medication are
        // free text with no foreign key, so this is how capture will look them up.
        ServiceCatalog::create([
            'code' => 'LAB-CBC', 'name' => 'Complete Blood Count',
            'category' => ServiceCatalog::CATEGORY_LABORATORY, 'unit' => 'test',
            'price' => 350.00, 'department' => '',
        ]);

        $catalog = $this->catalog();

        $exact = $catalog->findByName(ServiceCatalog::CATEGORY_LABORATORY, 'Complete Blood Count');
        $this->assertNotNull($exact);
        $this->assertSame(350.00, (float) $exact->price);

        $messy = $catalog->findByName(ServiceCatalog::CATEGORY_LABORATORY, '  complete blood count  ');
        $this->assertNotNull($messy, 'Clinicians rarely match the catalog casing exactly.');

        // An unknown test must resolve to nothing, not to the nearest row.
        $this->assertNull($catalog->findByName(ServiceCatalog::CATEGORY_LABORATORY, 'MRI'));
    }

    public function test_spacing_differences_do_not_defeat_a_name_lookup(): void
    {
        ServiceCatalog::create([
            'code' => 'MED-LOSARTAN', 'name' => 'Losartan 50 mg',
            'category' => ServiceCatalog::CATEGORY_PHARMACY, 'unit' => 'item',
            'price' => 35.00, 'department' => '',
        ]);

        $found = $this->catalog()->findByName(ServiceCatalog::CATEGORY_PHARMACY, 'Losartan 50mg');

        $this->assertNotNull($found, 'A dose written without a space must still resolve.');
        $this->assertSame(35.00, (float) $found->price);
    }

    public function test_the_page_is_reachable_and_lists_prices(): void
    {
        ServiceCatalog::create([
            'code' => 'ROOM-SURGERY', 'name' => 'Room & Board',
            'category' => ServiceCatalog::CATEGORY_ROOM, 'unit' => 'day',
            'price' => 2600.00, 'department' => 'Surgery',
        ]);

        $this->actingAs($this->billingUser())
            ->get(route('billing.service-catalog.index'))
            ->assertOk()
            ->assertSee('ROOM-SURGERY')
            ->assertSee('2,600.00');
    }

    /**
     * The filter row is a layout, and it has broken twice.
     *
     * It was a wrapping flex row holding Bootstrap .form-control elements, which
     * are width:100% - so every control, including the two dropdowns, stretched
     * to the full width of the page and stacked one per row, three words each.
     *
     * Both dropdowns were also upgraded to Tom Select, whose caret is sized by a
     * CDN stylesheet: while that request is in flight the control is already
     * upgraded but unstyled, and the arrow renders as a screen-filling chevron.
     * They are short static lists, so they stay native - the theme styles a bare
     * select identically - and opt out explicitly.
     */
    public function test_the_filter_controls_are_bounded_and_do_not_depend_on_the_cdn(): void
    {
        ServiceCatalog::create([
            'code' => 'LAB-CBC', 'name' => 'Complete Blood Count',
            'category' => ServiceCatalog::CATEGORY_LABORATORY, 'unit' => 'test',
            'price' => 350.00, 'department' => '',
        ]);

        $html = $this->actingAs($this->billingUser())
            ->get(route('billing.service-catalog.index'))
            ->assertOk()
            ->getContent();

        // Every select on the page, dialogs included: none of them is a list
        // worth searching, and all of them would otherwise depend on a CDN
        // stylesheet for the shape of their arrow.
        preg_match_all('/<select\b[^>]*>/i', $html, $selects);

        $this->assertNotEmpty($selects[0]);

        foreach ($selects[0] as $select) {
            $this->assertStringContainsString(
                'data-no-tomselect',
                $select,
                "This select must stay native: {$select}"
            );
        }

        // Bootstrap's .form-control is what made them full-width.
        $this->assertStringNotContainsString('class="form-control" name="q"', $html);

        // Ids must stay unique within this page's own markup: the modals reuse
        // the same fields, so the filter row needs its own - otherwise every
        // <label for> in a dialog binds to the filter's control instead.
        // (The layout's own markup is out of scope here.)
        preg_match_all('/\bid="(sc[^"]*)"/', $html, $matches);
        $duplicates = array_keys(array_filter(array_count_values($matches[1]), fn ($n) => $n > 1));

        $this->assertSame([], $duplicates, 'Duplicate element ids: '.implode(', ', $duplicates));

        $css = file_get_contents(public_path('assets/css/pages/service-catalog.css'));

        $this->assertMatchesRegularExpression(
            '/\.sc-filters-grid\s*\{[^}]*display:\s*grid/s',
            $css,
            'The filter row must be a grid so each control owns a column.'
        );
        $this->assertMatchesRegularExpression(
            '/\.sc-field select\s*\{[^}]*max-width:\s*100%/s',
            $css,
            'A dropdown must never be allowed to exceed its column.'
        );

        // An icon's rendered size is its font-size and nothing else, so leaving
        // it to the cascade is what let a single breadcrumb chevron paint at
        // the size of the viewport - and push the rest of the page below the
        // fold with it.
        $this->assertMatchesRegularExpression(
            '/\.sc-header-row i[^{]*\{[^}]*font-size:/s',
            $css,
            'Icons on this page must have a pinned size.'
        );
    }

    /**
     * Pagination has to look like the rest of the application and behave like it.
     *
     * This page was the only one in the codebase using Laravel's own ->links(),
     * which emits raw Bootstrap markup the theme styles nowhere - so the price list
     * had pagination no other page had. Every other list renders the same footer:
     * a "Showing X to Y of Z" line, then square numbered controls with a filled
     * primary for the current page.
     *
     * The links are anchors rather than the JS buttons those tables use, because
     * this list is server-paginated over a GET form - which means the filters have
     * to survive the jump, or page 2 silently shows the unfiltered list.
     */
    public function test_the_footer_and_pagination_match_the_module_and_keep_the_filters(): void
    {
        for ($i = 1; $i <= 30; $i++) {
            ServiceCatalog::create([
                'code' => 'LAB-'.$i,
                'name' => 'Panel '.$i,
                'category' => ServiceCatalog::CATEGORY_LABORATORY,
                'unit' => 'test',
                'price' => 100.0 + $i,
                'department' => '',
            ]);
        }

        $html = $this->actingAs($this->billingUser())
            ->get(route('billing.service-catalog.index', ['q' => 'Panel', 'category' => 'Laboratory']))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('Showing 1 to 10 of 30 results', $html);
        $this->assertStringContainsString('sc-table-footer', $html);
        $this->assertStringContainsString('sc-pagination', $html);

        // Laravel's own paginator must be gone: it is Bootstrap markup this
        // theme has no rules for, which is how it ended up here in the first place.
        $this->assertStringNotContainsString('class="pagination"', $html);
        $this->assertStringNotContainsString('rel="next"', $html);

        // Current page filled, marked for assistive tech, and every jump
        // carries the filters.
        $this->assertMatchesRegularExpression(
            '/class="active"[^>]*aria-current="page"[^>]*>\s*1\s*</',
            $html
        );

        preg_match_all('/href="([^"]*page=2[^"]*)"/', $html, $links);

        $this->assertNotEmpty($links[0], 'No link to page 2 was rendered.');

        foreach ($links[0] as $href) {
            $this->assertStringContainsString('q=Panel', $href, "Pagination dropped the search term: {$href}");
            $this->assertStringContainsString('category=Laboratory', $href, "Pagination dropped the category filter: {$href}");
        }

        $css = file_get_contents(public_path('assets/css/pages/service-catalog.css'));

        foreach (['.sc-table-footer', '.sc-pagination a', '.sc-pagination a.active'] as $selector) {
            $this->assertStringContainsString(
                $selector,
                $css,
                "The pagination control '{$selector}' has no styling, so it cannot match the module's."
            );
        }
    }

    public function test_a_billing_officer_can_add_a_price(): void
    {
        $this->actingAs($this->billingUser())
            ->post(route('billing.service-catalog.store'), [
                'code' => 'LAB-CBC',
                'name' => 'Complete Blood Count',
                'category' => ServiceCatalog::CATEGORY_LABORATORY,
                'unit' => 'test',
                'price' => '350.00',
                'department' => '',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('service_catalog', ['code' => 'LAB-CBC', 'price' => 350.00]);
    }

    public function test_a_physician_cannot_edit_the_price_list(): void
    {
        $physician = User::factory()->create();
        $physician->forceFill(['role' => 'Physician', 'status' => 'Active'])->save();

        // Physician has billing => NONE, so the module middleware rejects them
        // before the controller's own permission check is ever reached.
        $this->actingAs($physician->refresh())
            ->post(route('billing.service-catalog.store'), [
                'code' => 'LAB-CBC',
                'name' => 'Complete Blood Count',
                'category' => ServiceCatalog::CATEGORY_LABORATORY,
                'unit' => 'test',
                'price' => '350.00',
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('service_catalog', 0);
    }

    public function test_a_used_price_cannot_be_edited_in_place(): void
    {
        // Finalized bills point at the catalog row that priced them, so moving
        // the price would retroactively rewrite what a past invoice says.
        $row = ServiceCatalog::create([
            'code' => 'LAB-CBC', 'name' => 'Complete Blood Count',
            'category' => ServiceCatalog::CATEGORY_LABORATORY, 'unit' => 'test',
            'price' => 350.00, 'department' => '',
        ]);

        $this->actingAs($this->billingUser())
            ->put(route('billing.service-catalog.update', $row->id), [
                'name' => 'Complete Blood Count (CBC)',
                'category' => ServiceCatalog::CATEGORY_LABORATORY,
                'unit' => 'test',
                'price' => '999.00',
                'department' => '',
            ])
            ->assertRedirect();

        $row->refresh();
        $this->assertSame(350.00, (float) $row->price, 'The price must not move.');
        $this->assertSame('Complete Blood Count (CBC)', $row->name, 'Display fields may change.');
    }

    public function test_a_rate_is_superseded_by_deactivating_it(): void
    {
        $old = ServiceCatalog::create([
            'code' => 'LAB-CBC', 'name' => 'Complete Blood Count',
            'category' => ServiceCatalog::CATEGORY_LABORATORY, 'unit' => 'test',
            'price' => 350.00, 'department' => '',
        ]);

        $this->actingAs($this->billingUser())
            ->post(route('billing.service-catalog.toggle', $old->id))
            ->assertRedirect();

        $this->assertFalse($old->refresh()->active);
        $this->assertNull($this->catalog()->priceFor(ServiceCatalog::CATEGORY_LABORATORY));

        ServiceCatalog::create([
            'code' => 'LAB-CBC-2027', 'name' => 'Complete Blood Count',
            'category' => ServiceCatalog::CATEGORY_LABORATORY, 'unit' => 'test',
            'price' => 395.00, 'department' => '',
        ]);

        $this->assertSame(395.00, $this->catalog()->priceFor(ServiceCatalog::CATEGORY_LABORATORY));
    }

    public function test_expanded_categories_are_priceable(): void
    {
        // Panel correction: consultation, imaging, procedures, OR, anesthesia
        // and dialysis were being forced into "Professional Fee" or "Supplies".
        $this->actingAs($this->billingUser())
            ->post(route('billing.service-catalog.store'), [
                'code' => 'IMG-CHEST-XRAY',
                'name' => 'Chest X-Ray (PA)',
                'category' => ServiceCatalog::CATEGORY_IMAGING,
                'unit' => 'study',
                'price' => '550.00',
                'department' => '',
            ])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('service_catalog', [
            'code' => 'IMG-CHEST-XRAY',
            'category' => ServiceCatalog::CATEGORY_IMAGING,
            'unit' => 'study',
            'price' => 550.00,
        ]);
        $this->assertSame(550.00, $this->catalog()->priceFor(ServiceCatalog::CATEGORY_IMAGING));

        $this->assertContains(ServiceCatalog::CATEGORY_CONSULTATION, ServiceCatalog::CATEGORIES);
        $this->assertContains(ServiceCatalog::CATEGORY_PROCEDURE, ServiceCatalog::CATEGORIES);
        $this->assertContains(ServiceCatalog::CATEGORY_OPERATING_ROOM, ServiceCatalog::CATEGORIES);
        $this->assertContains(ServiceCatalog::CATEGORY_ANESTHESIA, ServiceCatalog::CATEGORIES);
        $this->assertContains(ServiceCatalog::CATEGORY_DIALYSIS, ServiceCatalog::CATEGORIES);
        $this->assertContains(ServiceCatalog::CATEGORY_OTHERS, ServiceCatalog::CATEGORIES);
    }
}
