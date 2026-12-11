<?php

namespace Tests\Feature;

use App\Models\PatientAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LandingPageTest extends TestCase
{
    use RefreshDatabase;

    private function makeStaff(): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => 'System Administrator', 'status' => 'Active'])->save();

        return $user->refresh();
    }

    private function makePatientAccount(): PatientAccount
    {
        $account = PatientAccount::create([
            'name' => 'Landing Probe',
            'email' => 'landing-'.uniqid().'@example.com',
            'password' => 'Password1!',
        ]);

        return $account->refresh();
    }

    public function test_guest_sees_landing_page_with_both_login_entry_points(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('Login as Hospital Staff')
            ->assertSee('Login as Patient')
            ->assertSee('href="'.route('login').'"', false)
            ->assertSee('href="'.route('portal.login').'"', false);
    }

    public function test_landing_page_has_about_modules_and_news_sections(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('About This System')
            ->assertSee('What This System Handles')
            ->assertSee('News &amp; Announcements', false)
            ->assertSee('Administration, Billing &amp; Healthcare Intelligence', false)
            ->assertSee('Electronic Medical Records')
            ->assertSee('Billing &amp; Discharge', false)
            ->assertSee('Healthcare Intelligence')
            ->assertSee('Patient Portal Enrollment Now Open')
            ->assertSee('Online Billing Statements and E-Receipts');
    }

    public function test_signed_in_staff_are_redirected_from_root_to_the_dashboard(): void
    {
        $this->actingAs($this->makeStaff())
            ->get('/')
            ->assertRedirect(route('dashboard'));
    }

    public function test_signed_in_patient_is_redirected_from_root_to_the_portal(): void
    {
        $this->actingAs($this->makePatientAccount(), 'patient')
            ->get('/')
            ->assertRedirect(route('portal.dashboard'));
    }
}
