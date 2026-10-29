<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserTypeTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role, 'status' => 'Active'])->save();

        return $user->refresh();
    }

    public function test_role_maps_to_the_five_panel_user_types(): void
    {
        $this->assertSame(User::USER_TYPE_SUPER_ADMIN, User::userTypeForRole('System Administrator'));
        $this->assertSame(User::USER_TYPE_ADMIN, User::userTypeForRole('Hospital Administrator'));
        $this->assertSame(User::USER_TYPE_STAFF, User::userTypeForRole('Nurse'));
        $this->assertSame(User::USER_TYPE_DOCTOR, User::userTypeForRole('Physician'));
        $this->assertSame(User::USER_TYPE_PATIENT, User::userTypeForRole('Patient'));
    }

    public function test_user_type_stays_in_step_when_role_changes(): void
    {
        $user = User::factory()->create();
        $this->assertSame(User::USER_TYPE_STAFF, $user->user_type);

        $user->forceFill(['role' => 'Physician'])->save();

        $this->assertSame(User::USER_TYPE_DOCTOR, $user->fresh()->user_type);
        $this->assertSame('Doctor', $user->fresh()->userTypeLabel());
    }

    public function test_label_falls_back_to_role_before_the_column_is_populated(): void
    {
        $user = new User();
        $user->forceFill(['role' => 'System Administrator']);

        $this->assertSame('Super Admin', $user->userTypeLabel());
    }

    public function test_admin_users_page_filters_by_user_type(): void
    {
        $admin = $this->makeUser('System Administrator');
        $physician = $this->makeUser('Physician');
        $this->makeUser('Nurse');

        $this->actingAs($admin)
            ->get(route('admin.users-roles', ['user_type' => User::USER_TYPE_DOCTOR]))
            ->assertOk()
            ->assertViewHas('users', function ($users) use ($physician) {
                return $users->total() === 1
                    && $users->first()->id === $physician->id;
            });
    }
}
