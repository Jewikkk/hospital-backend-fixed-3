<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\UserAccountRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Inbound HR1 (Core HR) sync: `php artisan corehr:sync-accounts` and the
 * Users & Roles "Sync HR1" button.
 *
 * HR1's database (users + employees) is faked as a second in-memory
 * sqlite connection; the HIMS side uses the normal test database.
 */
class Hr1SyncTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('database.connections.hr1', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => true,
        ]);
        DB::purge('hr1');

        Schema::connection('hr1')->create('users', function ($table) {
            $table->bigIncrements('id');
            $table->string('name');
            $table->string('email')->unique();
            $table->string('role');
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_login_at')->nullable();
            $table->timestamps();
        });
        Schema::connection('hr1')->create('employees', function ($table) {
            $table->bigIncrements('id');
            $table->string('employee_code')->nullable();
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('email')->nullable();
            $table->string('department')->nullable();
            $table->string('position')->nullable();
            $table->string('status')->default('active');
        });

        Http::fake([
            'api.pwnedpasswords.com*' => Http::response("000001111122222333334444455555666667:3\n", 200),
        ]);
    }

    // ------------------------------------------------------------------
    // Import behavior
    // ------------------------------------------------------------------

    public function test_sync_imports_new_employee_accounts(): void
    {
        $withProfile = $this->seedHr1User([
            'name' => 'Rosa Dela Cruz',
            'email' => 'rosa.delacruz@hr1.test',
            'role' => 'EMPLOYEE',
        ], ['employee_code' => 'EMP-HR1-001', 'department' => 'Nursing', 'position' => 'Nurse']);

        $withoutProfile = $this->seedHr1User([
            'name' => 'Paolo Reyes',
            'email' => 'paolo.reyes@hr1.test',
            'role' => 'EMPLOYEE',
        ]);

        $this->artisan('corehr:sync-accounts')->assertExitCode(0);

        $this->assertSame(2, UserAccountRequest::pending()->where('source', 'corehr')->count());

        $withProfileRow = UserAccountRequest::where('external_ref', 'HR1-'.$withProfile)->firstOrFail();
        $this->assertSame('Rosa Dela Cruz', $withProfileRow->name);
        $this->assertSame('rosa.delacruz@hr1.test', $withProfileRow->email);
        $this->assertSame('EMP-HR1-001', $withProfileRow->emp_id);
        $this->assertSame('Nursing', $withProfileRow->department);
        $this->assertNull($withProfileRow->suggested_role);
        $this->assertSame('corehr', $withProfileRow->source);
        $this->assertSame(
            ['hr1_user_id', 'hr1_role', 'employee_code', 'department', 'position', 'is_active', 'hr1_created_at'],
            array_keys($withProfileRow->payload)
        );

        $withoutProfileRow = UserAccountRequest::where('external_ref', 'HR1-'.$withoutProfile)->firstOrFail();
        $this->assertSame('HR1-'.$withoutProfile, $withoutProfileRow->emp_id); // fallback
        $this->assertSame('General', $withoutProfileRow->department);          // fallback

        // Audit line records the run.
        $this->assertDatabaseHas('activity_logs', [
            'module' => 'Administration',
            'action' => 'HR1 sync: imported 2 new account request(s)',
            'status' => 'Success',
        ]);
    }

    public function test_sync_excludes_super_admins_patients_and_inactive_accounts(): void
    {
        $this->seedHr1User(['email' => 'boss@hr1.test', 'role' => 'SUPER_ADMIN']);
        $this->seedHr1User(['email' => 'patient@hr1.test', 'role' => 'PATIENT']);
        $this->seedHr1User(['email' => 'offboarded@hr1.test', 'role' => 'EMPLOYEE', 'is_active' => 0]);

        $this->artisan('corehr:sync-accounts')->assertExitCode(0);

        $this->assertSame(0, UserAccountRequest::where('source', 'corehr')->count());
    }

    public function test_sync_is_idempotent(): void
    {
        $this->seedHr1User(['email' => 'first@hr1.test', 'role' => 'EMPLOYEE']);
        $this->seedHr1User(['email' => 'second@hr1.test', 'role' => 'EMPLOYEE']);

        $this->artisan('corehr:sync-accounts')->assertExitCode(0);
        $this->assertSame(2, UserAccountRequest::where('source', 'corehr')->count());

        // Second run: nothing new, no duplicates.
        $this->artisan('corehr:sync-accounts')->assertExitCode(0);
        $this->assertSame(2, UserAccountRequest::where('source', 'corehr')->count());
    }

    public function test_sync_skips_accounts_that_already_exist_in_hims(): void
    {
        $this->seedHr1User(['email' => 'hims.user@hr1.test', 'role' => 'EMPLOYEE']);

        User::factory()->create(['email' => 'hims.user@hr1.test']);

        $this->artisan('corehr:sync-accounts')->assertExitCode(0);

        $this->assertSame(0, UserAccountRequest::where('source', 'corehr')->count());
    }

    public function test_dry_run_imports_nothing(): void
    {
        $this->seedHr1User(['email' => 'dry.run@hr1.test', 'role' => 'EMPLOYEE']);

        $this->artisan('corehr:sync-accounts', ['--dry-run' => true])->assertExitCode(0);

        $this->assertSame(0, UserAccountRequest::where('source', 'corehr')->count());
    }

    public function test_a_broken_hr1_database_fails_gracefully(): void
    {
        Schema::connection('hr1')->drop('users');

        $this->artisan('corehr:sync-accounts')->assertExitCode(1);

        $this->assertDatabaseHas('activity_logs', [
            'module' => 'Administration',
            'action' => 'HR1 account sync failed',
            'severity' => 'Critical',
        ]);
    }

    // ------------------------------------------------------------------
    // Web button ("Sync HR1" on the Users & Roles page)
    // ------------------------------------------------------------------

    public function test_the_web_button_imports_for_admins(): void
    {
        $admin = $this->admin();
        $this->seedHr1User(['name' => 'Web Sync', 'email' => 'web.sync@hr1.test', 'role' => 'EMPLOYEE']);

        $this->actingAs($admin)
            ->post(route('admin.corehr.sync'))
            ->assertRedirect()
            ->assertSessionHas('status');

        $this->assertSame(1, UserAccountRequest::where('source', 'corehr')->count());
    }

    public function test_the_web_button_is_closed_to_non_admins(): void
    {
        $nurse = User::factory()->create();
        $nurse->forceFill(['role' => 'Nurse', 'status' => 'Active'])->save();

        $this->actingAs($nurse)
            ->post(route('admin.corehr.sync'))
            ->assertForbidden();
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    private int $seq = 0;

    /** @param array<string, mixed> $userOverrides * */
    private function seedHr1User(array $userOverrides = [], ?array $employee = null): int
    {
        $this->seq++;
        $email = $userOverrides['email'] ?? "hr1-user-{$this->seq}@hr1.test";

        $id = (int) DB::connection('hr1')->table('users')->insertGetId(array_merge([
            'name' => "HR1 User {$this->seq}",
            'email' => $email,
            'role' => 'EMPLOYEE',
            'is_active' => 1,
            'created_at' => now()->subDays($this->seq)->startOfSecond()->format('Y-m-d H:i:s'),
            'updated_at' => now()->format('Y-m-d H:i:s'),
        ], $userOverrides));

        if ($employee !== null) {
            DB::connection('hr1')->table('employees')->insert(array_merge([
                'employee_code' => null,
                'email' => $email,
            ], $employee));
        }

        return $id;
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => 'System Administrator', 'status' => 'Active'])->save();

        return $user->refresh();
    }
}
