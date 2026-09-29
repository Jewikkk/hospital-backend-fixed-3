<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    /**
     * The site root sends visitors to the dashboard.
     *
     * `routes/web.php` declares `/` as a redirect, which is the right shape
     * here: the dashboard is auth-gated, so a public 200 at `/` would either
     * expose a login screen to unauthenticated visitors or have to inline a
     * redirect in the view. This test previously asserted 200 against that
     * deliberate redirect and had been failing since the route was written.
     */
    public function test_the_application_root_redirects_to_the_dashboard(): void
    {
        $this->get('/')->assertRedirect(route('dashboard'));
    }

    /**
     * The redirect target itself is a real, working page for a signed-in user.
     */
    public function test_the_dashboard_renders_for_an_authenticated_user(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => 'Billing Officer', 'status' => 'Active'])->save();

        $this->actingAs($user->refresh())
            ->get(route('dashboard'))
            ->assertOk();
    }
}
