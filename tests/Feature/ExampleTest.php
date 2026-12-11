<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Guests landing on `/` see the public landing page with both login
     * entry points (staff + patient). Signed-in users are redirected
     * onward from the root route (covered in LandingPageTest).
     */
    public function test_the_application_root_shows_the_landing_page_to_guests(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('Login as Hospital Staff')
            ->assertSee('Login as Patient')
            ->assertSee('href="'.route('login').'"', false)
            ->assertSee('href="'.route('portal.login').'"', false);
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
