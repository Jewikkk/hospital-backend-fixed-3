<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;

use App\Models\ActivityLog;
use App\Models\BackupHistory;
use App\Models\BackupSchedule;
use App\Models\Report;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class AdminController extends Controller
{
    /**
     * Roles a System Administrator is allowed to assign through this UI.
     * 'Unassigned' is deliberately excluded — that state only exists as
     * the automatic landing spot for self-registration, not something an
     * admin should hand-pick when creating an account directly.
     */
    protected function assignableRoles(): array
    {
        return array_diff(array_keys(User::PERMISSIONS), ['Unassigned']);
    }

    public function usersRoles()
    {
        $users = User::orderBy('emp_id')->get();
        $stats = [
            'total_users' => User::count(),
            'active_users' => User::where('status', 'Active')->count(),
            'admins' => User::where('role', 'System Administrator')->orWhere('role', 'Hospital Administrator')->count(),
            'clinical_staff' => User::whereIn('role', ['Physician', 'Nurse'])->count(),
            'locked' => User::where('status', 'Locked')->count(),
            'pending_inv' => User::where('status', 'Pending')->count(),
        ];
        $roles = $this->assignableRoles();

        return view('pages.admin.users-roles', compact('users', 'stats', 'roles'));
    }

    /**
     * Real account creation. Admin-created accounts are pre-approved
     * (status Active, email pre-verified) since a System Administrator
     * is vouching for them directly — unlike public self-registration,
     * which lands as Unassigned/Pending and needs this same screen to
     * approve it.
     */
    public function storeUser(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'emp_id' => ['required', 'string', 'max:50', 'unique:users,emp_id'],
            'department' => ['required', 'string', 'max:255'],
            'role' => ['required', Rule::in($this->assignableRoles())],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'emp_id' => $validated['emp_id'],
            'department' => $validated['department'],
            'password' => $validated['password'],
            'mfa' => 'Disabled',
            'email_verified_at' => now(),
        ]);

        // role/status aren't mass-assignable (privilege-escalation guard —
        // see User model) so set them explicitly, same pattern as the seeder.
        $user->forceFill([
            'role' => $validated['role'],
            'status' => 'Active',
        ])->save();

        ActivityLog::create([
            'user' => $request->user()->name,
            'action' => "Created user account for {$user->name} ({$user->role})",
            'status' => 'Success',
            'severity' => 'Info',
            'logged_at' => now(),
        ]);

        return back()->with('status', "Account created for {$user->name}.");
    }

    public function updateUser(Request $request, User $user)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'emp_id' => ['required', 'string', 'max:50', Rule::unique('users', 'emp_id')->ignore($user->id)],
            'department' => ['required', 'string', 'max:255'],
            'role' => ['required', Rule::in($this->assignableRoles())],
        ]);

        // Guard: don't let the last System Administrator demote themself
        // (or be demoted) and lock everyone out of Administration.
        if ($user->role === 'System Administrator'
            && $validated['role'] !== 'System Administrator'
            && User::where('role', 'System Administrator')->count() <= 1) {
            return back()->withErrors(['role' => 'At least one System Administrator must remain.']);
        }

        $user->update([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'emp_id' => $validated['emp_id'],
            'department' => $validated['department'],
        ]);
        $user->forceFill(['role' => $validated['role']])->save();

        ActivityLog::create([
            'user' => $request->user()->name,
            'action' => "Updated user account for {$user->name} (role: {$user->role})",
            'status' => 'Success',
            'severity' => 'Info',
            'logged_at' => now(),
        ]);

        return back()->with('status', "Account updated for {$user->name}.");
    }

    public function toggleLock(Request $request, User $user)
    {
        abort_if($user->id === $request->user()->id, 403, 'You cannot lock your own account.');

        $newStatus = $user->status === 'Locked' ? 'Active' : 'Locked';

        if ($newStatus === 'Locked' && $user->role === 'System Administrator'
            && User::where('role', 'System Administrator')->where('status', 'Active')->count() <= 1) {
            return back()->withErrors(['status' => 'At least one active System Administrator must remain.']);
        }

        $user->forceFill(['status' => $newStatus])->save();

        ActivityLog::create([
            'user' => $request->user()->name,
            'action' => ($newStatus === 'Locked' ? 'Locked' : 'Unlocked')." user account {$user->name}",
            'status' => 'Success',
            'severity' => $newStatus === 'Locked' ? 'Warning' : 'Info',
            'logged_at' => now(),
        ]);

        return back()->with('status', "{$user->name} is now {$newStatus}.");
    }

    public function destroyUser(Request $request, User $user)
    {
        abort_if($user->id === $request->user()->id, 403, 'You cannot delete your own account.');

        if ($user->role === 'System Administrator' && User::where('role', 'System Administrator')->count() <= 1) {
            return back()->withErrors(['role' => 'At least one System Administrator must remain.']);
        }

        $name = $user->name;
        $user->delete();

        ActivityLog::create([
            'user' => $request->user()->name,
            'action' => "Deleted user account {$name}",
            'status' => 'Success',
            'severity' => 'Warning',
            'logged_at' => now(),
        ]);

        return back()->with('status', "Account for {$name} deleted.");
    }

    public function activityLogs()
    {
        $logs = ActivityLog::orderByDesc('logged_at')->get();
        $stats = [
            'total_activities' => $logs->count(),
            'successful' => $logs->where('status', 'Success')->count(),
            'warning' => $logs->where('severity', 'Warning')->count(),
            'critical' => $logs->where('severity', 'Critical')->count(),
            'unique_users' => $logs->unique('user')->count(),
            'failed_attempts' => $logs->where('status', 'Failed')->count(),
        ];

        return view('pages.admin.activity-logs', compact('logs', 'stats'));
    }

    public function systemSettings()
    {
        return view('pages.admin.system-settings');
    }

    public function backupRestore()
    {
        $schedules = BackupSchedule::get();
        $history = BackupHistory::orderByDesc('run_at')->get();
        // Real disk usage of the app's own storage; the DB/backups
        // themselves live wherever BackupHistory's file_size sums to —
        // shown separately in the view rather than guessed at here.
        $used = round(collect(\File::allFiles(storage_path('app')))->sum(fn ($f) => $f->getSize()) / 1048576, 2);

        return view('pages.admin.backup-restore', compact('schedules', 'history', 'used'));
    }
}