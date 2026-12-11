<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreUserRequest;
use App\Http\Requests\Admin\UpdateUserRequest;
use App\Jobs\PushAccountToCoreHr;
use App\Models\ActivityLog;
use App\Models\ArchiveEvent;
use App\Models\BackupHistory;
use App\Models\BackupSchedule;
use App\Models\Department;
use App\Models\Setting;
use App\Models\User;
use App\Models\UserAccountRequest;
use App\Services\AppearanceSettings;
use App\Services\ArchiveEvents;
use App\Services\AuditLogger;
use App\Services\BackupService;
use App\Services\BillingSettings;
use App\Services\DatabaseDumpService;
use App\Services\FleetSyncDispatcher;
use App\Services\Hr3SyncDispatcher;
use App\Services\LocaleSettings;
use App\Services\MaintenanceSettings;
use App\Services\MfaService;
use App\Services\NotificationSettings;
use App\Services\SettingsCache;
use App\Services\StepUp;
use App\Services\SupplyChainSyncDispatcher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use ZipArchive;

class AdminController extends Controller
{
    private function formatDevice(?string $ua): string
    {
        if (! $ua) {
            return 'Unknown device';
        }
        $ua = trim($ua);
        if (str_starts_with($ua, 'Chrome ') || str_starts_with($ua, 'Edge ') || str_starts_with($ua, 'Firefox') || str_starts_with($ua, 'Safari')) {
            return $ua;
        }
        $browser = 'Unknown Browser';
        $version = '';
        if (preg_match('/Edg\/([\d\.]+)/i', $ua, $m)) {
            $browser = 'Edge';
            $version = explode('.', $m[1])[0];
        } elseif (preg_match('/Chrome\/([\d\.]+)/i', $ua, $m) && ! str_contains($ua, 'Chromium')) {
            $browser = 'Chrome';
            $version = explode('.', $m[1])[0];
        } elseif (preg_match('/Firefox\/([\d\.]+)/i', $ua, $m)) {
            $browser = 'Firefox';
            $version = explode('.', $m[1])[0];
        } elseif (preg_match('/Version\/([\d\.]+).*Safari/i', $ua, $m)) {
            $browser = 'Safari';
            $version = explode('.', $m[1])[0];
        } elseif (str_contains(strtolower($ua), 'safari') && ! str_contains(strtolower($ua), 'chrome')) {
            $browser = 'Safari';
        }
        $os = 'Unknown OS';
        if (preg_match('/Windows NT 10\.0/i', $ua)) {
            $os = 'Windows 11/10';
        } elseif (preg_match('/Mac OS X ([\d_]+)/i', $ua, $m)) {
            $os = 'macOS '.str_replace('_', '.', $m[1]);
        } elseif (preg_match('/Android ([\d\.]+)/i', $ua, $m)) {
            $os = 'Android '.$m[1];
        } elseif (stripos($ua, 'Linux') !== false) {
            $os = 'Linux';
        }
        if ($version !== '') {
            return "$browser $version on $os";
        }

        return "$browser on $os";
    }

    /**
     * Roles a System Administrator is allowed to assign through this UI.
     * 'Unassigned' is deliberately excluded — that state only exists as
     * the automatic landing spot for self-registration, not something an
     * admin should hand-pick when creating an account directly.
     */
    public static function assignableRoles(): array
    {
        return array_diff(array_keys(User::PERMISSIONS), ['Unassigned']);
    }

    public function usersRoles(Request $request): View
    {
        $perPage = min((int) $request->input('per_page', 10), 100);
        $query = User::query();

        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('emp_id', 'like', "%{$search}%")
                    ->orWhere('department', 'like', "%{$search}%")
                    ->orWhere('role', 'like', "%{$search}%");
            });
        }
        if ($request->filled('role')) {
            $query->where('role', $request->input('role'));
        }
        if ($request->filled('user_type') && array_key_exists($request->input('user_type'), User::USER_TYPES)) {
            $query->where('user_type', $request->input('user_type'));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }
        if ($request->filled('department')) {
            $query->where('department', $request->input('department'));
        }

        $query->orderBy('emp_id');
        $users = $query->paginate($perPage)->withQueryString();

        $stats = [
            'total_users' => User::count(),
            'active_users' => User::where('status', 'Active')->count(),
            'admins' => User::where('role', 'System Administrator')->orWhere('role', 'Hospital Administrator')->count(),
            'clinical_staff' => User::whereIn('role', ['Physician', 'Nurse'])->count(),
            'locked' => User::where('status', 'Locked')->count(),
            'pending_inv' => User::where('status', 'Pending')->count(),
        ];
        $roles = self::assignableRoles();

        // Chart data — monthly trends for last 6 months
        $chartLabels = [];
        $chartTotalUsers = [];
        $chartActiveUsers = [];
        $chartAdmins = [];
        $chartClinical = [];
        $chartLocked = [];
        $chartPending = [];
        for ($i = 5; $i >= 0; $i--) {
            $month = now()->subMonths($i);
            $monthStart = $month->copy()->startOfMonth();
            $monthEnd = $month->copy()->endOfMonth();
            $chartLabels[] = $month->format('M');
            $chartTotalUsers[] = User::where('created_at', '<=', $monthEnd)->count();
            $chartActiveUsers[] = User::where('status', 'Active')->where('created_at', '<=', $monthEnd)->count();
            $chartAdmins[] = User::where(function ($q) {
                $q->where('role', 'System Administrator')->orWhere('role', 'Hospital Administrator');
            })->where('created_at', '<=', $monthEnd)->count();
            $chartClinical[] = User::whereIn('role', ['Physician', 'Nurse'])->where('created_at', '<=', $monthEnd)->count();
            $chartLocked[] = User::where('status', 'Locked')->where('created_at', '<=', $monthEnd)->count();
            $chartPending[] = User::where('status', 'Pending')->where('created_at', '<=', $monthEnd)->count();
        }

        // Role distribution donut
        $roleCounts = User::select('role', DB::raw('COUNT(*) as cnt'))->groupBy('role')->pluck('cnt', 'role');
        $totalUsers = $stats['total_users'];
        $roleLabels = $roleCounts->keys()->toArray();
        $rolePercentages = $roleCounts->map(fn ($c) => $totalUsers > 0 ? round(($c / $totalUsers) * 100, 1) : 0)->values()->toArray();

        // Departments for filter dropdown + Add User datalist (based on all departments in system)
        $deptFromUsers = User::distinct()->orderBy('department')->pluck('department')->filter()->toArray();
        $deptFromTable = Department::orderBy('name')->pluck('name')->toArray();
        $departments = collect(array_merge($deptFromUsers, $deptFromTable))->filter()->unique()->sort()->values()->toArray();

        // Compute deltas for users stats
        $now = Carbon::now();
        $startOfMonth = $now->copy()->startOfMonth();
        $startOfLastMonth = $now->copy()->subMonth()->startOfMonth();
        $endOfLastMonth = $now->copy()->subMonth()->endOfMonth();
        $totalThisMonth = User::where('created_at', '>=', $startOfMonth)->count();
        $totalLastMonth = User::whereBetween('created_at', [$startOfLastMonth, $endOfLastMonth])->count();
        $activeThisMonth = User::where('status', 'Active')->where('created_at', '>=', $startOfMonth)->count();
        $activeLastMonth = User::where('status', 'Active')->whereBetween('created_at', [$startOfLastMonth, $endOfLastMonth])->count();
        $adminsThisMonth = User::whereIn('role', ['System Administrator', 'Hospital Administrator'])->where('created_at', '>=', $startOfMonth)->count();
        $adminsLastMonth = User::whereIn('role', ['System Administrator', 'Hospital Administrator'])->whereBetween('created_at', [$startOfLastMonth, $endOfLastMonth])->count();
        $clinicalThisMonth = User::whereIn('role', ['Physician', 'Nurse'])->where('created_at', '>=', $startOfMonth)->count();
        $clinicalLastMonth = User::whereIn('role', ['Physician', 'Nurse'])->whereBetween('created_at', [$startOfLastMonth, $endOfLastMonth])->count();
        $lockedThisMonth = User::where('status', 'Locked')->where('created_at', '>=', $startOfMonth)->count();
        $lockedLastMonth = User::where('status', 'Locked')->whereBetween('created_at', [$startOfLastMonth, $endOfLastMonth])->count();
        $pendingThisMonth = User::where('status', 'Pending')->where('created_at', '>=', $startOfMonth)->count();
        $pendingLastMonth = User::where('status', 'Pending')->whereBetween('created_at', [$startOfLastMonth, $endOfLastMonth])->count();

        $deltas = [
            'total_users' => $totalLastMonth > 0 ? round((($totalThisMonth - $totalLastMonth) / $totalLastMonth) * 100, 1) : 0,
            'active_users' => $activeLastMonth > 0 ? round((($activeThisMonth - $activeLastMonth) / $activeLastMonth) * 100, 1) : 0,
            'admins' => $adminsLastMonth > 0 ? round((($adminsThisMonth - $adminsLastMonth) / $adminsLastMonth) * 100, 1) : 0,
            'clinical_staff' => $clinicalLastMonth > 0 ? round((($clinicalThisMonth - $clinicalLastMonth) / $clinicalLastMonth) * 100, 1) : 0,
            'locked' => $lockedLastMonth > 0 ? round((($lockedThisMonth - $lockedLastMonth) / $lockedLastMonth) * 100, 1) : 0,
            'pending_inv' => $pendingLastMonth > 0 ? round((($pendingThisMonth - $pendingLastMonth) / $pendingLastMonth) * 100, 1) : 0,
        ];

        // Recent activity feed
        $recentActivity = ActivityLog::orderByDesc('logged_at')
            ->take(5)
            ->get()
            ->map(fn ($log) => [
                'action' => $log->action,
                'time' => $log->logged_at->diffForHumans(),
            ]);

        // Security summary stats (real MFA enrollment, not the legacy label).
        $securityStats = [
            'mfa_enabled' => User::whereNotNull('two_factor_confirmed_at')->count(),
            'failed_logins_today' => ActivityLog::where('status', 'Failed')->whereDate('logged_at', today())->count(),
            'active_sessions' => User::where('status', 'Active')->count(),
        ];

        // Partner account-creation requests (SPRS/IBMS) for the sidebar
        // notification card. Wrapped like NotificationSettings so a code
        // push that lands before `php artisan migrate` degrades to an
        // empty card instead of a 500 on this page.
        try {
            $pendingAccountRequests = UserAccountRequest::pending()->orderByDesc('created_at')->take(5)->get();
            $pendingAccountRequestCount = UserAccountRequest::pending()->count();
        } catch (\Throwable $e) {
            $pendingAccountRequests = collect();
            $pendingAccountRequestCount = 0;
        }

        return view('pages.admin.users-roles', compact(
            'users', 'stats', 'roles', 'departments',
            'chartLabels', 'chartTotalUsers', 'chartActiveUsers', 'chartAdmins',
            'chartClinical', 'chartLocked', 'chartPending',
            'roleLabels', 'rolePercentages',
            'deltas', 'recentActivity', 'securityStats',
            'pendingAccountRequests', 'pendingAccountRequestCount'
        ));
    }

    /**
     * AJAX endpoint — returns only the table rows + pagination for
     * a filtered/sorted users query.
     */
    public function usersRolesData(Request $request): JsonResponse
    {
        $perPage = min((int) $request->input('per_page', 10), 100);
        $query = User::query();

        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('emp_id', 'like', "%{$search}%")
                    ->orWhere('department', 'like', "%{$search}%")
                    ->orWhere('role', 'like', "%{$search}%");
            });
        }
        if ($request->filled('role')) {
            $query->where('role', $request->input('role'));
        }
        if ($request->filled('user_type') && array_key_exists($request->input('user_type'), User::USER_TYPES)) {
            $query->where('user_type', $request->input('user_type'));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }
        if ($request->filled('department')) {
            $query->where('department', $request->input('department'));
        }

        $users = $query->orderBy('emp_id')->paginate($perPage)->withQueryString();

        $roles = self::assignableRoles();

        $roleClasses = [
            'System Administrator' => 'sysadmin',
            'Hospital Administrator' => 'hospadmin',
            'Medical Records Officer' => 'recordsofficer',
            'Billing Officer' => 'billing',
            'Cashier / Finance Officer' => 'cashier',
            'Claims Officer' => 'claims',
            'Physician' => 'physician',
            'Nurse' => 'nurse',
            'Data Analyst' => 'analyst',
            'Department Head' => 'depthead',
        ];

        $deptFromUsers = User::distinct()->orderBy('department')->pluck('department')->filter()->toArray();
        $deptFromTable = Department::orderBy('name')->pluck('name')->toArray();
        $departments = collect(array_merge($deptFromUsers, $deptFromTable))->filter()->unique()->sort()->values()->toArray();

        $html = view('pages.admin.partials.users-table', compact('users', 'roles', 'roleClasses', 'departments'))->render();
        $pagination = view('pages.admin.partials.users-pagination', compact('users'))->render();

        return response()->json(['html' => $html, 'pagination' => $pagination]);
    }

    /**
     * Quick availability check for Add User modal (live validation).
     * Called via AJAX: GET /admin/users/check-availability?field=email&value=foo@bar.com
     * Returns JSON { available, message, valid } without creating anything.
     */
    public function checkAvailability(Request $request): JsonResponse
    {
        $field = $request->input('field');
        $value = trim((string) $request->input('value', ''));
        $excludeId = $request->input('exclude_id');

        if (! in_array($field, ['email', 'emp_id'], true)) {
            return response()->json(['available' => false, 'message' => 'Invalid field.', 'valid' => false], 422);
        }
        if ($value === '') {
            return response()->json(['available' => false, 'message' => ucfirst(str_replace('_', ' ', $field)).' is required.', 'valid' => false]);
        }
        if ($field === 'email' && ! filter_var($value, FILTER_VALIDATE_EMAIL)) {
            return response()->json(['available' => false, 'message' => 'Invalid email format.', 'valid' => false]);
        }
        if ($field === 'emp_id' && strlen($value) < 3) {
            return response()->json(['available' => false, 'message' => 'Employee ID too short.', 'valid' => false]);
        }

        $query = User::where($field, $value);
        if ($excludeId) {
            $query->where('id', '!=', $excludeId);
        }
        $exists = $query->exists();

        if ($exists) {
            return response()->json([
                'available' => false,
                'valid' => false,
                'message' => ucfirst(str_replace('_', ' ', $field)).' already taken.',
            ]);
        }

        return response()->json([
            'available' => true,
            'valid' => true,
            'message' => ucfirst(str_replace('_', ' ', $field)).' is available.',
        ]);
    }

    /**
     * Real account creation. Admin-created accounts are pre-approved
     * (status Active, email pre-verified) since a System Administrator
     * is vouching for them directly — unlike public self-registration,
     * which lands as Unassigned/Pending and needs this same screen to
     * approve it.
     */
    public function storeUser(StoreUserRequest $request, SupplyChainSyncDispatcher $supplyChain, Hr3SyncDispatcher $hr3, FleetSyncDispatcher $fleet): RedirectResponse
    {
        abort_unless(auth()->user()->canEditModule('admin'), 403, 'You do not have permission to manage users.');

        $validated = $request->validated();

        // Account creation and — when the form was opened from a partner
        // account request — closing that request happen in one transaction,
        // so a failure can never leave a Converted request without its user
        // behind it. The request is re-read Pending under a lock here: an
        // already-dismissed/converted request is silently left alone.
        [$user, $fromRequest] = DB::transaction(function () use ($validated, $request) {
            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'emp_id' => $validated['emp_id'],
                'department' => $validated['department'],
                'password' => $validated['password'],
                'mfa' => 'Disabled',
            ]);

            // role/status/email_verified_at aren't mass-assignable (privilege-
            // escalation guard — see the User model) so set them explicitly, same
            // pattern as the seeder. Passing email_verified_at through create()
            // used to throw a MassAssignmentException 500 on every Add User.
            $user->forceFill([
                'role' => $validated['role'],
                'status' => 'Active',
                'email_verified_at' => now(),
            ])->save();

            $fromRequest = null;
            if (! empty($validated['account_request_id'])) {
                $fromRequest = UserAccountRequest::where('id', $validated['account_request_id'])
                    ->where('status', UserAccountRequest::STATUS_PENDING)
                    ->lockForUpdate()
                    ->first();
                $fromRequest?->convert($user, $request->user());
            }

            return [$user, $fromRequest];
        });

        $action = $fromRequest
            ? "Created user account for {$user->name} ({$user->role}) from {$fromRequest->source} account request"
            : "Created user account for {$user->name} ({$user->role})";

        $details = [
            'email' => $user->email,
            'role' => $user->role,
            'emp_id' => $user->emp_id,
            'department' => $user->department,
        ];
        if ($fromRequest) {
            $details['account_request_id'] = $fromRequest->id;
            $details['source'] = $fromRequest->source;
        }

        AuditLogger::log($action, 'Administration', $details, 'Info', 'Success', $request->user());

        // Core HR sync — AFTER commit, best-effort. The account exists
        // whether or not Core HR is reachable; a failed push is audited
        // (see PushAccountToCoreHr::failed()) and re-pushable with
        // `php artisan corehr:repush <id>`.
        try {
            PushAccountToCoreHr::dispatch(
                $user->id,
                $fromRequest?->id,
                $request->user()->id,
                $fromRequest?->source ?? 'manual',
                $fromRequest?->external_ref,
                $fromRequest?->created_at?->toIso8601String(),
                now()->toIso8601String(),
            );
        } catch (\Throwable $e) {
            AuditLogger::log(
                "Core HR push could not be scheduled for {$user->name} ({$user->emp_id})",
                'Administration',
                ['user_id' => $user->id, 'error' => $e->getMessage()],
                'Critical', 'Failed', $request->user()
            );
        }

        // Supply Chain (LOG1) sync — AFTER commit, best-effort. Roles without
        // a LOG1 mapping are skipped inside the job. A request pulled from
        // LOG1's queue passes its AR- id so it marks provisioned + activates.
        $supplyChain->created($user, $request->user(), $fromRequest?->external_ref);

        // HR3 sync — AFTER commit, best-effort. A pulled HR3 account is
        // already linked (hr3_user_id set by convert()), so this PATCHes
        // the existing HR3 record; a manually created System Administrator
        // is POSTed and HR3 sends its own activation email. Roles without
        // an HR3 mapping are skipped inside the job.
        $hr3->created($user, $request->user());

        // Fleet Management (LOG2) sync — AFTER commit, best-effort. A
        // fleet-origin request passes its AR- id (and adopts its requested
        // fleet role inside the job); manual creations use the role map.
        $fleet->created($user, $request->user(), $fromRequest?->source === 'fleet' ? $fromRequest->external_ref : null);

        return back()->with('status', "Account created for {$user->name}.");
    }

    public function updateUser(UpdateUserRequest $request, User $user, SupplyChainSyncDispatcher $supplyChain, Hr3SyncDispatcher $hr3, FleetSyncDispatcher $fleet): RedirectResponse
    {
        abort_unless(auth()->user()->canEditModule('admin'), 403, 'You do not have permission to manage users.');

        $validated = $request->validated();

        // Guard: don't let the last System Administrator demote themself
        // (or be demoted) and lock everyone out of Administration.
        if (! $user->hr3_monitor_only
            && $user->role === 'System Administrator'
            && $validated['role'] !== 'System Administrator'
            && User::where('role', 'System Administrator')->where('hr3_monitor_only', false)->count() <= 1) {
            return back()->withErrors(['role' => 'At least one System Administrator must remain.']);
        }

        $user->update([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'emp_id' => $validated['emp_id'],
            'department' => $validated['department'],
        ]);
        $user->forceFill(['role' => $validated['role']])->save();

        AuditLogger::log(
            "Updated user account for {$user->name} (role: {$user->role})",
            'Administration',
            ['email' => $user->email, 'new_role' => $validated['role'], 'department' => $validated['department']],
            'Info', 'Success', $request->user()
        );

        $supplyChain->updated($user, $request->user());
        $hr3->updated($user, $request->user());
        $fleet->updated($user, $request->user());

        return back()->with('status', "Account updated for {$user->name}.");
    }

    public function toggleLock(Request $request, User $user, SupplyChainSyncDispatcher $supplyChain, Hr3SyncDispatcher $hr3, FleetSyncDispatcher $fleet): RedirectResponse
    {
        abort_unless(auth()->user()->canEditModule('admin'), 403, 'You do not have permission to manage users.');
        abort_if($user->id === $request->user()->id, 403, 'You cannot lock your own account.');
        // HR3 monitor-only records may be lock/unlocked here: that is the
        // control that enables/disables their HR3-side login (see
        // PushUserToHr3). They still cannot authenticate into HIMS.

        $newStatus = $user->status === 'Locked' ? 'Active' : 'Locked';

        if ($newStatus === 'Locked' && ! $user->hr3_monitor_only && $user->role === 'System Administrator'
            && User::where('role', 'System Administrator')->where('hr3_monitor_only', false)->where('status', 'Active')->count() <= 1) {
            return back()->withErrors(['status' => 'At least one active System Administrator must remain.']);
        }

        $user->forceFill(['status' => $newStatus])->save();

        AuditLogger::log(
            ($newStatus === 'Locked' ? 'Locked' : 'Unlocked')." user account {$user->name}",
            'Administration',
            ['target_email' => $user->email, 'new_status' => $newStatus],
            $newStatus === 'Locked' ? 'Warning' : 'Info', 'Success', $request->user()
        );

        $supplyChain->statusChanged($user, $request->user());
        $hr3->statusChanged($user, $request->user());
        $fleet->statusChanged($user, $request->user());

        return back()->with('status', "{$user->name} is now {$newStatus}.");
    }

    /**
     * Admin MFA reset: wipes enrollment (TOTP secret, recovery codes,
     * email codes). The user can re-enroll anytime from Profile > MFA.
     * Cannot reset your own MFA while logged in — use Profile > MFA instead.
     */
    public function resetMfa(Request $request, User $user): RedirectResponse
    {
        abort_unless(auth()->user()->canEditModule('admin'), 403, 'You do not have permission to manage users.');
        abort_if($user->id === $request->user()->id, 403, 'To change your own MFA, use Profile > Multi-Factor Authentication.');

        MfaService::resetFor($user, $request->user());

        return back()->with('status', "MFA reset for {$user->name}.");
    }

    /**
     * Archive (soft-delete) a user account — reversible. Immediately
     * revokes every Sanctum API token and web session row so the account
     * is cut off from all devices the moment it is archived (defense in
     * depth: the auth provider already refuses to resolve trashed users).
     */
    public function archiveUser(Request $request, User $user, SupplyChainSyncDispatcher $supplyChain, Hr3SyncDispatcher $hr3, FleetSyncDispatcher $fleet): RedirectResponse
    {
        abort_unless(auth()->user()->canEditModule('admin'), 403, 'You do not have permission to manage users.');
        abort_if($user->id === $request->user()->id, 403, 'You cannot archive your own account.');

        if ($user->trashed()) {
            return back()->with('status', "Account for {$user->name} is already archived.");
        }

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        // Last-active-admin guard runs only when archiving an ACTIVE admin
        // (archived rows are already excluded by the SoftDeletes scope).
        if (! $user->hr3_monitor_only && $user->role === 'System Administrator' && User::where('role', 'System Administrator')->where('hr3_monitor_only', false)->count() <= 1) {
            return back()->withErrors(['role' => 'At least one System Administrator must remain.']);
        }

        $name = $user->name;

        DB::transaction(function () use ($user) {
            $user->tokens()->delete();
            DB::table('sessions')->where('user_id', $user->id)->delete();
            $user->delete();
        });

        ArchiveEvents::record(
            $user,
            'user',
            'Administration',
            ArchiveEvent::ACTION_ARCHIVE,
            $validated['reason'],
            $request->user(),
            $user->email
        );

        AuditLogger::log(
            "Archived user account {$name}",
            'Administration',
            ['archived_role' => $user->role ?? null, 'note' => 'API tokens and sessions revoked'],
            'Warning', 'Success', $request->user()
        );

        $supplyChain->archived($user, $request->user());
        $hr3->archived($user, $request->user());
        $fleet->archived($user, $request->user());

        return back()->with('status', "Account for {$name} archived. Sessions and API tokens revoked.");
    }

    /** Restore an archived user account. Tokens/sessions stay revoked — the user must log in fresh. */
    public function restoreUser(Request $request, User $user, Hr3SyncDispatcher $hr3, FleetSyncDispatcher $fleet): RedirectResponse
    {
        abort_unless(auth()->user()->canEditModule('admin'), 403, 'You do not have permission to manage users.');

        abort_unless($user->trashed(), 422, 'Account is not archived.');

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $user->restore();

        ArchiveEvents::record(
            $user,
            'user',
            'Administration',
            ArchiveEvent::ACTION_RESTORE,
            $validated['reason'],
            $request->user(),
            $user->email
        );

        AuditLogger::log(
            "Restored user account {$user->name}",
            'Administration',
            ['restored_role' => $user->role ?? null],
            'Info', 'Success', $request->user()
        );

        // Archive pushed `status: inactive` to HR3; restoring must push
        // `active` back or the HR3 account stays disabled while HIMS is
        // active again.
        $hr3->restored($user, $request->user());
        $fleet->restored($user, $request->user());

        return back()->with('status', "Account for {$user->name} restored.");
    }

    /**
     * Permanently delete an archived user — System Administrator only,
     * step-up auth (own password + mandatory reason), throttled, and the
     * record must already be archived (never destroys an active account).
     *
     * activity_logs.user_id is nullOnDelete so the audit trail survives
     * with the actor name denormalized in the `user` column.
     */
    public function forceDeleteUser(Request $request, User $user): RedirectResponse
    {
        abort_unless($request->user()->role === 'System Administrator', 403, 'Only a System Administrator can permanently delete accounts.');
        abort_if($user->id === $request->user()->id, 403, 'You cannot permanently delete your own account.');
        // Monitor-only records stay linked to their HR3 account — disable
        // HR3 access via Archive instead of permanently deleting here.
        abort_if($user->hr3_monitor_only, 403, 'This is an HR3 monitor-only account. Archive it to disable HR3 access instead of permanently deleting it.');
        abort_unless($user->trashed(), 422, 'Account must be archived before it can be permanently deleted.');

        // No last-admin guard here: the target is already archived, so the
        // active-admin count cannot change. The actor is themselves an
        // active System Administrator (proved by the role gate above).

        $validated = $request->validate([
            'password' => ['required', 'current_password'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $name = $user->name;
        $userId = $user->id;

        DB::transaction(function () use ($user) {
            $user->tokens()->delete();
            DB::table('sessions')->where('user_id', $user->id)->delete();
            $user->forceDelete();
        });

        ArchiveEvents::record(
            $user,
            'user',
            'Administration',
            ArchiveEvent::ACTION_FORCE_DELETE,
            $validated['reason'],
            $request->user(),
            $user->email
        );

        AuditLogger::log(
            "Permanently deleted user account {$name}",
            'Administration',
            ['reason' => $validated['reason'], 'deleted_user_id' => $userId],
            'Warning', 'Success', $request->user()
        );

        return back()->with('status', "Account for {$name} permanently deleted.");
    }

    /** Archive Center owns the listing now; this route stays as a deep link. */
    public function archivedUsers(Request $request): RedirectResponse
    {
        return redirect()->route('archive.center', ['module' => 'sas', 'search' => $request->input('search')]);
    }

    public function activityLogs(Request $request): View
    {
        $perPage = min((int) $request->input('per_page', 10), 100);
        $query = ActivityLog::query();

        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function ($q) use ($search) {
                $q->where('user', 'like', "%{$search}%")
                    ->orWhere('action', 'like', "%{$search}%")
                    ->orWhere('module', 'like', "%{$search}%")
                    ->orWhere('details', 'like', "%{$search}%");
            });
        }

        if ($request->filled('user')) {
            $query->where('user', $request->input('user'));
        }
        if ($request->filled('module')) {
            $query->where('module', $request->input('module'));
        }
        if ($request->filled('action')) {
            $query->where('action', $request->input('action'));
        }
        if ($request->filled('severity')) {
            $query->where('severity', $request->input('severity'));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }
        if ($request->filled('date_from')) {
            $query->where('logged_at', '>=', $request->input('date_from'));
        }
        if ($request->filled('date_to')) {
            $query->where('logged_at', '<=', $request->input('date_to').' 23:59:59');
        }

        $query->orderByDesc('logged_at');

        // Stats are always computed over the FULL unfiltered dataset
        $allLogs = ActivityLog::query();
        $stats = [
            'total_activities' => $allLogs->count(),
            'successful' => (clone $allLogs)->where('status', 'Success')->count(),
            'warning' => (clone $allLogs)->where('severity', 'Warning')->count(),
            'critical' => (clone $allLogs)->where('severity', 'Critical')->count(),
            'unique_users' => (clone $allLogs)->distinct('user')->count('user'),
            'failed_attempts' => (clone $allLogs)->where('status', 'Failed')->count(),
        ];

        $logs = $query->paginate($perPage)->withQueryString();

        $filterOptions = [
            'users' => ActivityLog::distinct()->orderBy('user')->pluck('user')->toArray(),
            'modules' => ActivityLog::distinct()->orderBy('module')->pluck('module')->toArray(),
            'actions' => ActivityLog::distinct()->orderBy('action')->pluck('action')->toArray(),
            'severities' => ActivityLog::distinct()->orderBy('severity')->pluck('severity')->toArray(),
            'statuses' => ActivityLog::distinct()->orderBy('status')->pluck('status')->toArray(),
        ];

        // Chart data — monthly trends for last 6 months
        $chartLabels = [];
        $chartTotal = [];
        $chartSuccessful = [];
        $chartWarning = [];
        $chartCritical = [];
        $chartUniqueUsers = [];
        $chartFailed = [];
        for ($i = 5; $i >= 0; $i--) {
            $month = now()->subMonths($i);
            $monthStart = $month->copy()->startOfMonth();
            $monthEnd = $month->copy()->endOfMonth();
            $chartLabels[] = $month->format('M');
            $chartTotal[] = ActivityLog::whereBetween('logged_at', [$monthStart, $monthEnd])->count();
            $chartSuccessful[] = ActivityLog::whereBetween('logged_at', [$monthStart, $monthEnd])->where('status', 'Success')->count();
            $chartWarning[] = ActivityLog::whereBetween('logged_at', [$monthStart, $monthEnd])->where('severity', 'Warning')->count();
            $chartCritical[] = ActivityLog::whereBetween('logged_at', [$monthStart, $monthEnd])->where('severity', 'Critical')->count();
            $chartUniqueUsers[] = ActivityLog::whereBetween('logged_at', [$monthStart, $monthEnd])->distinct('user')->count('user');
            $chartFailed[] = ActivityLog::whereBetween('logged_at', [$monthStart, $monthEnd])->where('status', 'Failed')->count();
        }

        // Severity donut
        $totalLogs = $stats['total_activities'];
        $severityPercentages = [
            $totalLogs > 0 ? round(($stats['successful'] / $totalLogs) * 100, 1) : 0,
            $totalLogs > 0 ? round(($stats['warning'] / $totalLogs) * 100, 1) : 0,
            $totalLogs > 0 ? round(($stats['critical'] / $totalLogs) * 100, 1) : 0,
        ];

        // Top users by activity count
        $topUsers = ActivityLog::select('user', DB::raw('COUNT(*) as cnt'))
            ->groupBy('user')
            ->orderByDesc('cnt')
            ->take(5)
            ->pluck('cnt', 'user');

        // Log categories (modules)
        $logCategories = ActivityLog::select('module', DB::raw('COUNT(*) as cnt'))
            ->groupBy('module')
            ->orderByDesc('cnt')
            ->get();

        // Recent critical activities
        $criticalActivities = ActivityLog::where('severity', 'Critical')
            ->orderByDesc('logged_at')
            ->take(5)
            ->get();

        // Compute deltas for activity log stats
        $now = Carbon::now();
        $startOfMonth = $now->copy()->startOfMonth();
        $startOfLastMonth = $now->copy()->subMonth()->startOfMonth();
        $endOfLastMonth = $now->copy()->subMonth()->endOfMonth();
        $totalThisMonth = ActivityLog::where('logged_at', '>=', $startOfMonth)->count();
        $totalLastMonth = ActivityLog::whereBetween('logged_at', [$startOfLastMonth, $endOfLastMonth])->count();
        $successfulThisMonth = ActivityLog::where('status', 'Success')->where('logged_at', '>=', $startOfMonth)->count();
        $successfulLastMonth = ActivityLog::where('status', 'Success')->whereBetween('logged_at', [$startOfLastMonth, $endOfLastMonth])->count();
        $warningThisMonth = ActivityLog::where('severity', 'Warning')->where('logged_at', '>=', $startOfMonth)->count();
        $warningLastMonth = ActivityLog::where('severity', 'Warning')->whereBetween('logged_at', [$startOfLastMonth, $endOfLastMonth])->count();
        $criticalThisMonth = ActivityLog::where('severity', 'Critical')->where('logged_at', '>=', $startOfMonth)->count();
        $criticalLastMonth = ActivityLog::where('severity', 'Critical')->whereBetween('logged_at', [$startOfLastMonth, $endOfLastMonth])->count();
        $usersThisMonth = ActivityLog::where('logged_at', '>=', $startOfMonth)->distinct('user')->count('user');
        $usersLastMonth = ActivityLog::whereBetween('logged_at', [$startOfLastMonth, $endOfLastMonth])->distinct('user')->count('user');
        $failedThisMonth = ActivityLog::where('status', 'Failed')->where('logged_at', '>=', $startOfMonth)->count();
        $failedLastMonth = ActivityLog::where('status', 'Failed')->whereBetween('logged_at', [$startOfLastMonth, $endOfLastMonth])->count();

        $deltas = [
            'total_activities' => $totalLastMonth > 0 ? round((($totalThisMonth - $totalLastMonth) / $totalLastMonth) * 100, 1) : 0,
            'successful' => $successfulLastMonth > 0 ? round((($successfulThisMonth - $successfulLastMonth) / $successfulLastMonth) * 100, 1) : 0,
            'warning' => $warningLastMonth > 0 ? round((($warningThisMonth - $warningLastMonth) / $warningLastMonth) * 100, 1) : 0,
            'critical' => $criticalLastMonth > 0 ? round((($criticalThisMonth - $criticalLastMonth) / $criticalLastMonth) * 100, 1) : 0,
            'unique_users' => $usersLastMonth > 0 ? round((($usersThisMonth - $usersLastMonth) / $usersLastMonth) * 100, 1) : 0,
            'failed_attempts' => $failedLastMonth > 0 ? round((($failedThisMonth - $failedLastMonth) / $failedLastMonth) * 100, 1) : 0,
        ];

        return view('pages.admin.activity-logs', compact(
            'logs', 'stats', 'filterOptions',
            'chartLabels', 'chartTotal', 'chartSuccessful', 'chartWarning',
            'chartCritical', 'chartUniqueUsers', 'chartFailed',
            'severityPercentages', 'topUsers', 'logCategories', 'criticalActivities',
            'deltas'
        ));
    }

    /**
     * AJAX endpoint — returns only the table rows + pagination for a
     * filtered/sorted activity-log query so the page can refresh
     * without a full reload.
     */
    public function activityLogsData(Request $request): JsonResponse
    {
        $perPage = min((int) $request->input('per_page', 10), 100);
        $query = ActivityLog::query();

        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function ($q) use ($search) {
                $q->where('user', 'like', "%{$search}%")
                    ->orWhere('action', 'like', "%{$search}%")
                    ->orWhere('module', 'like', "%{$search}%")
                    ->orWhere('details', 'like', "%{$search}%");
            });
        }

        if ($request->filled('user')) {
            $query->where('user', $request->input('user'));
        }
        if ($request->filled('module')) {
            $query->where('module', $request->input('module'));
        }
        if ($request->filled('action')) {
            $query->where('action', $request->input('action'));
        }
        if ($request->filled('severity')) {
            $query->where('severity', $request->input('severity'));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }
        if ($request->filled('date_from')) {
            $query->where('logged_at', '>=', $request->input('date_from'));
        }
        if ($request->filled('date_to')) {
            $query->where('logged_at', '<=', $request->input('date_to').' 23:59:59');
        }

        $logs = $query->orderByDesc('logged_at')->paginate($perPage)->withQueryString();

        $moduleClasses = [
            'Electronic Medical Records' => 'emr',
            'Billing & Discharge' => 'billing',
            'Insurance Claims' => 'insurance',
            'Healthcare Analytics' => 'analytics',
            'Authentication' => 'auth',
            'Administration' => 'admin',
            // Written by StepUp and MfaService. Without this a failed MFA
            // attempt or a rate-limited step-up rendered as an Electronic
            // Medical Records event, because the fallback was 'emr' - so the
            // security rows in an audit log were wearing the wrong colour.
            'Security' => 'security',
        ];
        $severityClasses = [
            'Info' => 'info',
            'Warning' => 'warning',
            'Critical' => 'critical',
        ];

        $html = view('pages.admin.activity-logs-table', compact('logs', 'moduleClasses', 'severityClasses'))->render();
        $pagination = view('pages.admin.activity-logs-pagination', compact('logs'))->render();

        return response()->json(['html' => $html, 'pagination' => $pagination]);
    }

    public function systemSettings(Request $request): View
    {
        $settings = Setting::pluck('setting_value', 'setting_key')->toArray();

        $isMaintenance = app()->isDownForMaintenance();
        try {
            $dbVersion = DB::selectOne('SELECT VERSION() as v')->v ?? 'Unknown';
            $dbStatus = 'Connected';
        } catch (\Throwable $e) {
            $dbVersion = 'Unavailable';
            $dbStatus = 'Disconnected';
        }
        $lastBackup = BackupHistory::where('status', 'Success')->orderByDesc('run_at')->first();
        $appVersion = config('app.version', 'v2.3.1');

        $statusInfo = [
            'system_status' => $isMaintenance ? 'Maintenance' : 'Operational',
            'system_status_sub' => $isMaintenance ? 'System is in maintenance mode' : 'All systems are running normally',
            'app_version' => $appVersion,
            'app_updated' => $settings['app_updated_at'] ?? 'May 01, 2026',
            'db_status' => $dbStatus,
            'db_version' => $dbVersion,
            'backup_status' => $lastBackup ? 'Up to date' : 'No backups yet',
            'backup_sub' => $lastBackup ? 'Last backup: '.$lastBackup->run_at->format('M d, Y h:i A') : 'No successful backup found',
            'license' => $settings['license_type'] ?? 'Premium',
            'license_expiry' => $settings['license_expiry'] ?? 'May 01, 2027',
        ];

        // Roles tab: live counts instead of hardcoded "10 roles / 87 permissions".
        $realRoles = array_diff(array_keys(User::PERMISSIONS), ['Unassigned']);
        $rolesCount = count($realRoles);
        $permissionCount = 0;
        foreach ($realRoles as $role) {
            foreach (User::PERMISSIONS[$role] as $access) {
                if ($access !== User::NONE) {
                    $permissionCount++;
                }
            }
        }

        // Footer: last settings update (null when never saved) + active timezone.
        try {
            $lastUpdated = Setting::max('updated_at');
        } catch (\Throwable $e) {
            $lastUpdated = null;
        }

        // MFA Management card: enrollment stats + per-user lookup/reset.
        // Search runs only when queried so the page stays cheap by default.
        $mfaStats = [
            'enrolled' => User::whereNotNull('two_factor_confirmed_at')->count(),
            'total' => User::count(),
        ];
        $mfaSearch = trim((string) $request->query('mfa_search', ''));
        $mfaUsers = [];
        if ($mfaSearch !== '') {
            $like = '%'.str_replace(['%', '_', '\\'], '', $mfaSearch).'%';
            $mfaUsers = User::where(function ($q) use ($like) {
                $q->where('name', 'like', $like)
                    ->orWhere('email', 'like', $like)
                    ->orWhere('emp_id', 'like', $like);
            })->orderBy('name')->limit(10)->get();
        }

        return view('pages.admin.system-settings', compact('settings', 'statusInfo', 'rolesCount', 'permissionCount', 'lastUpdated', 'mfaStats', 'mfaUsers', 'mfaSearch'));
    }

    public function storeSystemSettings(Request $request): RedirectResponse
    {
        abort_unless(auth()->user()->canEditModule('admin'), 403, 'You do not have permission to manage system settings.');

        $validated = $request->validate([
            'system_name' => ['required', 'string', 'max:255'],
            'system_short_name' => ['required', 'string', 'max:50'],
            'default_dashboard' => ['nullable', 'string', Rule::in(['Executive Dashboard', 'EMR Dashboard', 'Billing Dashboard', 'Analytics Dashboard'])],
            'items_per_page' => ['nullable', Rule::in(['10', '25', '50', '100'])],
            // Localization-owned (single source of truth in Localization tab).
            'date_format' => ['nullable', Rule::in(['MMM DD, YYYY', 'DD/MM/YYYY', 'MM/DD/YYYY', 'YYYY-MM-DD'])],
            'time_format' => ['nullable', Rule::in(['12 Hour', '24 Hour'])],
            'timezone' => ['nullable', Rule::in(['Asia/Manila', 'Asia/Singapore', 'Asia/Tokyo', 'UTC', 'America/New_York'])],
            'currency' => ['nullable', Rule::in(['PHP (₱)', 'USD ($)', 'EUR (€)'])],
            'system_language' => ['nullable', Rule::in(['English (US)', 'Filipino'])],
            'first_day_of_week' => ['nullable', Rule::in(['Sunday', 'Monday'])],
            'number_format' => ['nullable', Rule::in(['1,234.56', '1.234,56'])],
            'measurement_units' => ['nullable', Rule::in(['Metric (kg, cm)', 'Imperial (lb, in)'])],
            'session_timeout' => ['nullable', Rule::in(['2', '3', '5', '15', '30', '60', '120'])],
            'max_login_attempts' => ['nullable', Rule::in(['3', '5', '10'])],
            // 3 minutes is the default: shared ward workstations make an
            // unattended session a patient-privacy exposure, so the short option
            // has to be selectable or the default cannot be kept.
            'idle_session_timeout' => ['nullable', Rule::in(['2', '3', '5', '15', '30', '60', '120'])],
            'max_concurrent_sessions' => ['nullable', Rule::in(['1', '3', '5', '10'])],
            'account_lockout_duration' => ['nullable', Rule::in(['15', '30', '60'])],
            'ip_restriction' => ['nullable', Rule::in(['Disabled', 'Enabled'])],
            'ip_whitelist' => ['nullable', 'string', 'max:1000', 'regex:/^[0-9a-zA-Z\.\,\s\/:]+$/'],
            'password_min_length' => ['nullable', Rule::in(['6', '7', '8', '9', '10', '11', '12', '13', '14'])],
            'mfa_email_code_ttl' => ['nullable', Rule::in(['5', '10', '15', '30'])],
            'email_verification_expire' => ['nullable', Rule::in(['2', '5', '10', '15', '30'])],
            'mfa_allowed_methods' => ['nullable', Rule::in(['totp,email', 'totp', 'email'])],
            'password_expiration_days' => ['nullable', Rule::in(['0', '30', '60', '90', '180'])],
            'password_prevent_reuse' => ['nullable', Rule::in(['0', '1', '2', '3', '4', '5', '6', '7', '8', '9', '10'])],
            'audit_log_retention_days' => ['nullable', Rule::in(['30', '90', '180', '365'])],
            // Internal DSR working target (days). Proposed default 15, pending
            // DPO approval. Distinct from any statutory deadline and never
            // presented as one.
            'dsr_target_days' => ['nullable', Rule::in(['7', '15', '30'])],
            'hospital_name' => ['required', 'string', 'max:255'],
            'hospital_type' => ['nullable', 'string', 'max:100'],
            'hospital_bed_capacity' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'hospital_address' => ['nullable', 'string', 'max:500'],
            'hospital_phone' => ['nullable', 'string', 'max:50'],
            'hospital_email' => ['nullable', 'email', 'max:255'],
            'hospital_tin' => ['nullable', 'string', 'max:50'],
            'hospital_philhealth_no' => ['nullable', 'string', 'max:100'],
            'hospital_doh_license_no' => ['nullable', 'string', 'max:100'],
            'hospital_license_expiry' => ['nullable', 'date'],
            // Billing / Insurance / Documents / Maintenance / Appearance (were unvalidated free-text).
            'invoice_prefix' => ['nullable', 'string', 'max:20'],
            'receipt_prefix' => ['nullable', 'string', 'max:20'],
            'default_tax_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'rounding_method' => ['nullable', 'string', 'max:100'],
            'default_payment_terms' => ['nullable', 'string', 'max:100'],
            'late_payment_grace_period' => ['nullable', Rule::in(['0', '7', '15', '30'])],
            // Step-up authorization window and policy for finalize/void/restore/refund.
            'billing_stepup_window_minutes' => ['nullable', 'integer', 'min:1', 'max:120'],
            'insurance_credit_unblocks_discharge' => ['nullable', Rule::in(['0', '1'])],
            'claim_number_format' => ['nullable', 'string', 'max:50'],
            'default_insurance_provider' => ['nullable', 'string', 'max:100'],
            'claim_submission_deadline' => ['nullable', Rule::in(['30', '60', '90'])],
            'appeal_window' => ['nullable', Rule::in(['7', '15', '30'])],
            'max_file_size' => ['nullable', Rule::in(['5', '10', '25', '50'])],
            'allowed_file_types' => ['nullable', 'string', 'max:255'],
            'document_retention_period' => ['nullable', Rule::in(['3', '5', '7', '10'])],
            'default_watermark' => ['nullable', 'string', 'max:100'],
            'log_retention_period' => ['nullable', Rule::in(['30', '90', '180', '365'])],
            'auto_purge_temp_files' => ['nullable', Rule::in(['Daily', 'Weekly', 'Monthly', 'Disabled'])],
            'cache_lifetime' => ['nullable', Rule::in(['1', '6', '12', '24', '48'])],
            'maintenance_scheduled_window' => ['nullable', 'string', 'max:255'],
            'maintenance_message' => ['nullable', 'string', 'max:500'],
            'accent_color' => ['nullable', Rule::in(['#15803D', '#2563EB', '#7C5CFC', '#D97706', '#DC2626', '#0AA6C9'])],
            'interface_theme' => ['nullable', Rule::in(['Light', 'Dark', 'System Default'])],
            'sidebar_style' => ['nullable', Rule::in(['Expanded', 'Collapsed by default'])],
            'font_size' => ['nullable', Rule::in(['Default', 'Large', 'Extra Large'])],
            'table_density' => ['nullable', Rule::in(['Comfortable', 'Compact'])],
            'system_logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg', 'max:2048'],
            'favicon' => ['nullable', 'file', 'mimes:ico,png', 'max:1024'],
        ]);

        // The shared supervisor PIN that used to sit here is gone. It was one bcrypt
        // hash in the settings table that every member of staff who knew it could
        // use, and it recorded nobody - so an invoice void or a refund left no
        // trace of who authorized it. Void, restore and refund now re-verify the
        // operator's own second factor instead, which is attributable.
        //
        // What replaced it is a policy switch, so it goes through the generic
        // validated key loop below rather than a bespoke block.

        $toggleKeys = [
            'feature_emr', 'feature_billing', 'feature_insurance_claims', 'feature_analytics',
            'feature_readmission', 'feature_notifications', 'feature_api_access',
            'mfa_required_all', 'mfa_required_admins', 'mfa_required_clinical',
            'sso_enabled', 'remember_device',
            'email_notifications', 'sms_notifications', 'in_app_notifications', 'daily_digest',
            'notify_security_events', 'notify_readmission_alerts', 'notify_backup_failures', 'notify_low_storage',
            'auto_generate_receipt', 'send_invoice_email',
            // Step-up policy for finalize / void / restore / refund. Off by
            // default because mfa_required_* is seeded to '0' for every role,
            // so `mfa.enrolled` is inert and a fresh Billing Officer has no
            // second factor; demanding one would lock them out of posting a
            // bill. On means an unenrolled account cannot step up at all.
            'billing_stepup_requires_mfa',
            'auto_submit_claims', 'require_document_verification', 'require_claim_doc_verification', 'notify_claim_status',
            'auto_flag_expiring_documents',
            'maintenance_mode',
            'password_require_uppercase', 'password_require_lowercase', 'password_require_numbers', 'password_require_special',
        ];

        $allKeys = array_merge(
            array_keys($validated),
            $toggleKeys,
            [
                'default_dashboard', 'items_per_page',
                'session_timeout', 'max_login_attempts',
                'mfa_allowed_methods', 'mfa_email_code_ttl', 'email_verification_expire',
                'hospital_type', 'hospital_bed_capacity', 'hospital_tin',
                'hospital_philhealth_no', 'hospital_doh_license_no', 'hospital_license_expiry',
                'idle_session_timeout', 'max_concurrent_sessions', 'account_lockout_duration',
                'ip_restriction', 'ip_whitelist', 'password_min_length', 'password_require_uppercase',
                'password_require_lowercase', 'password_require_numbers', 'password_require_special',
                'password_expiration_days', 'password_prevent_reuse', 'audit_log_retention_days',
                'dsr_target_days',
                'invoice_prefix', 'receipt_prefix', 'default_tax_rate', 'rounding_method',
                'default_payment_terms', 'late_payment_grace_period',
                'billing_stepup_window_minutes', 'insurance_credit_unblocks_discharge',
                'claim_number_format', 'default_insurance_provider', 'claim_submission_deadline', 'appeal_window',
                'require_claim_doc_verification',
                'max_file_size', 'allowed_file_types', 'document_retention_period', 'default_watermark',
                'auto_flag_expiring_documents',
                'log_retention_period', 'auto_purge_temp_files', 'cache_lifetime',
                'maintenance_scheduled_window', 'maintenance_message',
                'accent_color', 'interface_theme', 'sidebar_style', 'font_size', 'table_density',
                'system_language', 'first_day_of_week', 'number_format', 'measurement_units',
                'date_format', 'time_format', 'timezone', 'currency',
            ]
        );

        // Handle General Settings file uploads (logo / favicon)
        if ($request->hasFile('system_logo')) {
            $path = $request->file('system_logo')->store('system', 'public');
            Setting::updateOrCreate(['setting_key' => 'system_logo'], ['setting_value' => $path, 'group' => 'general']);
        }
        if ($request->hasFile('favicon')) {
            $path = $request->file('favicon')->store('system', 'public');
            Setting::updateOrCreate(['setting_key' => 'favicon'], ['setting_value' => $path, 'group' => 'general']);
        }

        // Exclude file keys from generic string handling (already stored as paths above)
        $fileKeys = ['system_logo', 'favicon'];
        $allKeys = array_diff($allKeys, $fileKeys);

        foreach ($allKeys as $key) {
            $value = $request->input($key);
            // Toggles that are unchecked won't be in the request — treat as '0'
            if (in_array($key, $toggleKeys)) {
                $value = $request->boolean($key) ? '1' : '0';
            }
            if ($value !== null) {
                Setting::updateOrCreate(
                    ['setting_key' => $key],
                    ['setting_value' => $value, 'group' => $this->settingGroup($key)]
                );
            }
        }

        // "Session Timeout" on the General tab and "Idle Session Timeout" on
        // the Security tab are the same policy. Keep them mirrored instead of
        // letting an administrator see one number and enforce another.
        $sessionTimeout = $request->input('idle_session_timeout') ?? $request->input('session_timeout');
        if ($sessionTimeout !== null && in_array((string) $sessionTimeout, ['2', '3', '5', '15', '30', '60', '120'], true)) {
            foreach (['idle_session_timeout' => 'security', 'session_timeout' => 'general'] as $key => $group) {
                Setting::updateOrCreate(
                    ['setting_key' => $key],
                    ['setting_value' => (string) $sessionTimeout, 'group' => $group]
                );
            }
        }

        // Backward compat: legacy General-tab key mirrors the canonical Maintenance key.
        if ($request->has('maintenance_mode')) {
            Setting::updateOrCreate(
                ['setting_key' => 'feature_maintenance_mode'],
                ['setting_value' => $request->boolean('maintenance_mode') ? '1' : '0', 'group' => 'features']
            );
        }

        // Build details with actually submitted general settings for clarity (no brackets - rendered as pills)
        $details = [];
        foreach (['system_name', 'system_short_name', 'default_dashboard', 'items_per_page', 'session_timeout', 'max_login_attempts'] as $k) {
            if ($request->has($k)) {
                $details[$k] = $request->input($k);
            }
        }
        if ($request->hasFile('system_logo')) {
            $details['system_logo'] = 'updated';
        }
        if ($request->hasFile('favicon')) {
            $details['favicon'] = 'updated';
        }
        if (empty($details)) {
            $details = ['updated_keys' => implode(', ', array_filter($allKeys, fn ($k) => $request->has($k)))];
        }

        AuditLogger::log('Updated system settings', 'Administration', $details, 'Info', 'Success', $request->user());

        // Branding/appearance caches must reflect the new values immediately
        // instead of waiting out the cache-lifetime setting.
        try {
            Cache::forget('auth-brand');
            SettingsCache::flush();
            BillingSettings::flushCache();
            NotificationSettings::flushCache();
            AppearanceSettings::flushCache();
            LocaleSettings::flushCache();
            MaintenanceSettings::flushCache();
        } catch (\Throwable $e) {
            // Cache failures must never block a settings save.
        }

        return back()->with('status', 'System settings saved successfully.');
    }

    protected function settingGroup(string $key): string
    {
        $map = [
            'system_name' => 'general', 'system_short_name' => 'general',
            'default_dashboard' => 'general', 'items_per_page' => 'general',
            'session_timeout' => 'general', 'max_login_attempts' => 'general',
            'date_format' => 'localization', 'time_format' => 'localization',
            'timezone' => 'localization', 'currency' => 'localization',
            'hospital_name' => 'hospital', 'hospital_type' => 'hospital',
            'hospital_bed_capacity' => 'hospital', 'hospital_address' => 'hospital',
            'hospital_phone' => 'hospital', 'hospital_email' => 'hospital',
            'hospital_tin' => 'hospital', 'hospital_philhealth_no' => 'hospital',
            'hospital_doh_license_no' => 'hospital', 'hospital_license_expiry' => 'hospital',
            'mfa_required_admins' => 'security', 'mfa_required_clinical' => 'security',
            'mfa_required_all' => 'security',
            'mfa_allowed_methods' => 'security', 'mfa_email_code_ttl' => 'security',
            'email_verification_expire' => 'security',
            'sso_enabled' => 'security', 'remember_device' => 'security',
            'idle_session_timeout' => 'security', 'max_concurrent_sessions' => 'security',
            'account_lockout_duration' => 'security', 'ip_restriction' => 'security', 'ip_whitelist' => 'security',
            'password_min_length' => 'security', 'password_require_uppercase' => 'security',
            'password_require_lowercase' => 'security', 'password_require_numbers' => 'security',
            'password_require_special' => 'security', 'password_expiration_days' => 'security',
            'password_prevent_reuse' => 'security', 'audit_log_retention_days' => 'security',
            'email_notifications' => 'notifications', 'sms_notifications' => 'notifications',
            'in_app_notifications' => 'notifications', 'daily_digest' => 'notifications',
            'notify_security_events' => 'notifications', 'notify_readmission_alerts' => 'notifications',
            'notify_backup_failures' => 'notifications', 'notify_low_storage' => 'notifications',
            'invoice_prefix' => 'billing', 'receipt_prefix' => 'billing',
            'default_tax_rate' => 'billing', 'rounding_method' => 'billing',
            'default_payment_terms' => 'billing', 'late_payment_grace_period' => 'billing',
            'auto_generate_receipt' => 'billing', 'send_invoice_email' => 'billing',
            'billing_stepup_requires_mfa' => 'billing', 'billing_stepup_window_minutes' => 'billing',
            // Stale read removed. insurance_credit_unblocks_discharge was read by
            // PatientBalance and by no UI, validation list or settingGroup() for
            // months, so the knob deciding whether an unremitted insurer credit
            // releases a discharge could not be reached from the application at
            // all. Wired properly this time.
            'insurance_credit_unblocks_discharge' => 'billing',
            'claim_number_format' => 'insurance', 'default_insurance_provider' => 'insurance',
            'claim_submission_deadline' => 'insurance', 'appeal_window' => 'insurance',
            'auto_submit_claims' => 'insurance', 'require_claim_doc_verification' => 'insurance',
            'notify_claim_status' => 'insurance',
            'max_file_size' => 'documents', 'allowed_file_types' => 'documents',
            'document_retention_period' => 'documents', 'default_watermark' => 'documents',
            'require_document_verification' => 'documents',
            'auto_flag_expiring_documents' => 'documents',
            'log_retention_period' => 'maintenance', 'auto_purge_temp_files' => 'maintenance',
            'cache_lifetime' => 'maintenance', 'maintenance_scheduled_window' => 'maintenance',
            'maintenance_message' => 'maintenance', 'maintenance_mode' => 'maintenance',
            'feature_maintenance_mode' => 'maintenance',
            'accent_color' => 'appearance', 'interface_theme' => 'appearance',
            'sidebar_style' => 'appearance', 'font_size' => 'appearance',
            'table_density' => 'appearance',
            'system_language' => 'localization', 'first_day_of_week' => 'localization',
            'number_format' => 'localization', 'measurement_units' => 'localization',
        ];

        return $map[$key] ?? 'general';
    }

    public function backupRestore(): View
    {
        $schedules = BackupSchedule::get();
        $history = BackupHistory::orderByDesc('run_at')->paginate(10);
        // File::allFiles() throws DirectoryNotFoundException for a missing path.
        // Fresh container images (HostForge) have no storage/app because the
        // runtime upload root is deliberately untracked — every other scan on
        // this page guards with File::isDirectory(); this one must too.
        $appDir = storage_path('app');
        $used = round(
            File::isDirectory($appDir)
                ? collect(File::allFiles($appDir))->sum(fn ($f) => $f->getSize()) / 1048576
                : 0,
            2
        );

        // Storage breakdown donut. The backup directory comes from the service so
        // the figure on screen is the directory actually being written to, and
        // uploads are measured across every leaf that exists rather than only
        // storage/app/public, which this application never creates.
        $backupDir = BackupService::dir();
        $backupSize = File::isDirectory($backupDir)
            ? round(collect(File::allFiles($backupDir))->sum(fn ($f) => $f->getSize()) / 1048576, 2)
            : 0;
        $filesSize = round(
            collect(BackupService::uploadDirectories())
                ->flatMap(fn (string $dir) => File::isDirectory($dir) ? File::allFiles($dir) : [])
                ->sum(fn ($f) => $f->getSize()) / 1048576,
            2
        );
        $logsDir = storage_path('logs');
        $logsSize = File::isDirectory($logsDir)
            ? round(collect(File::allFiles($logsDir))->sum(fn ($f) => $f->getSize()) / 1048576, 2)
            : 0;
        $otherSize = max(0, round($used - $backupSize - $filesSize - $logsSize, 2));

        $totalStorage = max(1, $backupSize + $filesSize + $logsSize + $otherSize);
        $storageLabels = ['Backups', 'Files & Documents', 'Logs', 'Other'];
        $storagePercentages = [
            round(($backupSize / $totalStorage) * 100, 1),
            round(($filesSize / $totalStorage) * 100, 1),
            round(($logsSize / $totalStorage) * 100, 1),
            round(($otherSize / $totalStorage) * 100, 1),
        ];
        $storageBreakdown = [
            ['label' => 'Database Backups', 'color' => 'var(--primary)', 'size' => $backupSize, 'pct' => $storagePercentages[0]],
            ['label' => 'Files & Documents', 'color' => '#2563EB', 'size' => $filesSize, 'pct' => $storagePercentages[1]],
            ['label' => 'Transaction Logs', 'color' => '#7C5CFC', 'size' => $logsSize, 'pct' => $storagePercentages[2]],
            ['label' => 'Other', 'color' => '#94A3B8', 'size' => $otherSize, 'pct' => $storagePercentages[3]],
        ];

        // Stats for header (use full table, not just current page)
        $lastBackup = BackupHistory::where('status', 'Success')->orderByDesc('run_at')->first();
        $totalBackups = BackupHistory::count();
        $successfulBackups = BackupHistory::where('status', 'Success')->count();

        return view('pages.admin.backup-restore', compact(
            'schedules', 'history', 'used',
            'storageLabels', 'storagePercentages', 'storageBreakdown',
            'lastBackup', 'totalBackups', 'successfulBackups'
        ));
    }

    /**
     * Create a new backup: dump the database, zip the dump together with every
     * uploaded file under AES-256 encryption. The resulting file is stored
     * under storage/backups/ and a record (with SHA-256 checksum + expiry) is
     * written to backup_history.
     */
    public function runBackup(Request $request): RedirectResponse
    {
        if (! auth()->check() || ! auth()->user()->canEditModule('admin')) {
            abort(403, 'You do not have permission to create backups.');
        }

        $timestamp = now()->format('Y-m-d_His');
        $backupName = "hims_backup_{$timestamp}";
        $backupDir = (string) config('backup.dir', storage_path('backups'));
        File::ensureDirectoryExists($backupDir);

        $sqlFile = $backupDir."/{$backupName}.sql";
        $zipFile = $backupDir."/{$backupName}.zip";

        try {
            // Encryption key first: fail fast before touching the DB.
            $zipPassword = BackupService::requireKey();

            // 1. Dump the database — via mysqldump/mariadb-dump when a binary
            //    exists, otherwise the pure-PHP PDO dump (managed containers
            //    like HostForge ship neither client binary).
            File::put($sqlFile, DatabaseDumpService::dump());

            // 2. Zip the database dump + every uploaded file (AES-256 encrypted)
            $zip = new ZipArchive;
            if ($zip->open($zipFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new \RuntimeException('Could not create zip archive.');
            }
            $zip->setPassword($zipPassword);

            $dbEntry = "{$backupName}/database.sql";
            $zip->addFile($sqlFile, $dbEntry);
            BackupService::encryptEntry($zip, $dbEntry, $zipPassword);

            // Uploaded files come from every leaf that exists, not a hardcoded
            // storage/app/public. That directory does not exist in this
            // application, so the archive used to contain the database and nothing
            // else - a restore would have silently lost every uploaded document
            // while reporting success.
            $archivedFiles = 0;
            foreach (BackupService::uploadDirectories() as $label => $directory) {
                foreach (File::allFiles($directory) as $file) {
                    $relative = ltrim(str_replace($directory, '', $file->getPathname()), '\\/');
                    $entry = "{$backupName}/storage/{$label}/{$relative}";
                    $zip->addFile($file->getPathname(), $entry);
                    BackupService::encryptEntry($zip, $entry, $zipPassword);
                    $archivedFiles++;
                }
            }

            $zip->close();

            // 3. Remove the raw SQL file (encrypted zip contains it)
            File::delete($sqlFile);

            // 4. Record in backup_history (checksum + expiry for retention)
            $sizeBytes = File::size($zipFile);
            $fileSize = BackupService::formatBytes($sizeBytes);
            // Retention belongs to the schedule that owns this backup type. It
            // used to be the minimum across every active schedule, so a 3-day
            // transaction log shortened the life of every archive including the
            // yearly one.
            $retentionDays = BackupService::retentionDays('Full Backup');
            $backup = BackupHistory::create([
                'backup_name' => $backupName,
                'backup_type' => 'Full Backup',
                'run_at' => now(),
                'size' => $fileSize,
                'status' => 'Success',
                'created_by' => $request->user()->name,
                // Stored relative to the storage directory so a moved deployment
                // still finds its archives.
                'storage_path' => BackupService::relative($zipFile),
                'checksum_sha256' => BackupService::checksum($zipFile),
                'encryption_algorithm' => BackupService::ALGORITHM,
                'encrypted_at' => now(),
                'expires_at' => now()->addDays($retentionDays),
            ]);

            AuditLogger::log(
                "Created backup: {$backupName} ({$fileSize})",
                'Administration',
                [
                    'backup_id' => $backup->id,
                    'file' => basename($zipFile),
                    'size' => $fileSize,
                    'size_bytes' => $sizeBytes,
                    'archived_files' => $archivedFiles,
                    'algorithm' => BackupService::ALGORITHM,
                ],
                'Info', 'Success', $request->user()
            );

            $extra = $archivedFiles > 0
                ? ', '.$archivedFiles.' uploaded file(s) included'
                : ', no uploaded files were present';

            return back()->with('success', "Backup created successfully: {$backupName} ({$fileSize}{$extra}).");

        } catch (\Throwable $e) {
            BackupHistory::create([
                'backup_name' => $backupName,
                'backup_type' => 'Full Backup',
                'run_at' => now(),
                'size' => null,
                'status' => 'Failed',
                'created_by' => $request->user()->name,
            ]);

            AuditLogger::log(
                "Backup failed: {$backupName}",
                'Administration',
                ['error' => $e->getMessage()],
                'Critical', 'Failed', $request->user()
            );

            return back()->with('error', "Backup failed: {$e->getMessage()}");
        }
    }

    /**
     * Restore the system from a backup. The zip must contain a .sql file
     * and optionally a storage/ directory.
     */
    public function restoreBackup(Request $request, BackupHistory $backup): RedirectResponse
    {
        if (! auth()->check() || ! auth()->user()->canEditModule('admin')) {
            abort(403, 'You do not have permission to restore backups.');
        }

        // The archive's location comes from the row's recorded storage_path, not from
        // re-deriving it from the display name. Rebuilding it is what let a row
        // and its file drift apart until every download 302'd to nothing.
        $zipPath = BackupService::resolve($backup);

        if ($zipPath === null) {
            abort(400, 'Invalid backup name.');
        }

        if (! File::exists($zipPath)) {
            return back()->with('error', 'The archive for this backup is no longer on disk. It may have been pruned by retention, in which case the history row is kept for the audit trail only.');
        }

        try {
            // Integrity check: refuse to restore a tampered/corrupt archive.
            if (! empty($backup->checksum_sha256)) {
                $actual = hash_file('sha256', $zipPath);
                if ($actual === false || ! hash_equals((string) $backup->checksum_sha256, $actual)) {
                    throw new \RuntimeException('Backup checksum mismatch — file may be corrupt or tampered. Restore aborted.');
                }
            }

            $zip = new ZipArchive;
            if ($zip->open($zipPath) !== true) {
                throw new \RuntimeException('Could not open backup zip (wrong BACKUP_ENCRYPTION_KEY or corrupt file).');
            }
            // Encrypted archives need the password after open, before extract.
            $zip->setPassword(BackupService::requireKey());

            $tmpDir = storage_path("app/tmp_restore_{$backup->id}");
            File::ensureDirectoryExists($tmpDir);
            $zip->extractTo($tmpDir);
            $zip->close();

            // SECURITY: Validate extracted filenames for path traversal
            // sequences (e.g. "..") that could write files outside the
            // intended restore directory.
            $allFiles = File::allFiles($tmpDir);
            foreach ($allFiles as $file) {
                $relative = ltrim(str_replace($tmpDir, '', $file->getPathname()), '\\/');
                if (str_contains($relative, '..')) {
                    File::deleteDirectory($tmpDir);
                    throw new \RuntimeException('Backup archive contains unsafe file paths — restore aborted.');
                }
            }

            // Find and import the SQL dump
            $sqlFiles = File::glob($tmpDir.'/*/*.sql');
            if (empty($sqlFiles)) {
                throw new \RuntimeException('No .sql file found in backup.');
            }

            $sqlFile = $sqlFiles[0];

            // Replay the dump — via the mysql/mariadb client when available,
            // otherwise through the pure-PHP PDO path (see DatabaseDumpService).
            DatabaseDumpService::restore(File::get($sqlFile));

            // Restore storage files (skip the backups directory itself)
            $storageDirs = File::glob($tmpDir.'/*/storage/*');
            $publicPath = storage_path('app/public');
            foreach ($storageDirs as $item) {
                if (File::isDirectory($item)) {
                    $dirName = basename($item);
                    if ($dirName === 'backups') {
                        continue;
                    }
                    File::copyDirectory($item, $publicPath.'/'.$dirName);
                } elseif (File::isFile($item)) {
                    File::copy($item, $publicPath.'/'.basename($item));
                }
            }

            // Cleanup temp directory
            File::deleteDirectory($tmpDir);

            $backup->forceFill(['restored_at' => now()])->saveQuietly();

            AuditLogger::log(
                "Restored system from backup: {$backup->backup_name}",
                'Administration',
                ['backup_id' => $backup->id],
                'Warning'
            );

            return back()->with('success', "System restored from backup: {$backup->backup_name}.");

        } catch (\Throwable $e) {
            File::deleteDirectory(storage_path("app/tmp_restore_{$backup->id}"));

            AuditLogger::log(
                "Restore failed from backup: {$backup->backup_name}",
                'Administration',
                ['error' => $e->getMessage(), 'backup_id' => $backup->id],
                'Critical', 'Failed', $request->user()
            );

            return back()->with('error', "Restore failed: {$e->getMessage()}");
        }
    }

    /**
     * Download a backup archive.
     *
     * The archive is AES-256 encrypted, which Windows Explorer's built-in ZIP reader
     * cannot open at all - it reports the file as empty or damaged. 7-Zip or WinZip
     * will open it with the passphrase. The UI says so, because "the file is empty"
     * was the natural conclusion when nothing on the page mentioned it.
     */
    public function downloadBackup(BackupHistory $backup): BinaryFileResponse|RedirectResponse
    {
        if (! auth()->check() || ! auth()->user()->canEditModule('admin')) {
            abort(403, 'You do not have permission to download backups.');
        }

        $zipPath = BackupService::resolve($backup);

        if ($zipPath === null) {
            abort(400, 'Invalid backup name.');
        }

        if (! File::exists($zipPath)) {
            return back()->with('error', 'The archive for this backup is no longer on disk. It may have been pruned by retention, in which case the history row is kept for the audit trail only.');
        }

        $sizeBytes = File::size($zipPath);

        return response()->download($zipPath, "{$backup->backup_name}.zip", [
            'Content-Type' => 'application/zip',
            'X-Backup-Encryption' => (string) ($backup->encryption_algorithm ?: BackupService::ALGORITHM),
            'X-Backup-Size-Bytes' => (string) $sizeBytes,
        ]);
    }

    /**
     * Hand over the database dump in plaintext.
     *
     * The archives are AES-256, which is correct for a file containing every
     * patient record and useless to anyone without the vaulted key. It is also
     * true that Windows Explorer cannot read WinZip AES: it lists the entry and
     * its size, then fails the extraction with an unspecified error, which reads
     * as an empty or corrupt file. Assuming the recipient has 7-Zip installed is
     * not good enough.
     *
     * So this produces a readable copy on request. What that costs:
     *
     * - the archive on disk is untouched and stays encrypted;
     * - the caller must be an administrator AND satisfy a step-up verification
     *   for this exact action. The shared freshness window is deliberately
     *   ignored here: it is generous on purpose so one verification can cover a
     *   burst of billing work, and that generosity does not extend to releasing
     *   the whole database;
     * - the handover is written to the audit log with the operator, the backup,
     *   and the size of what left.
     */
    public function exportReadableBackup(Request $request, BackupHistory $backup): Response|RedirectResponse
    {
        if (! auth()->check() || ! auth()->user()->canEditModule('admin')) {
            abort(403, 'You do not have permission to export backups.');
        }

        if (! BackupService::hasArtifact($backup)) {
            return back()->with('error', 'The archive for this backup is no longer on disk, so there is nothing to export.');
        }

        $stepUp = new StepUp;

        if (! $stepUp->canStepUp(auth()->user())) {
            return back()->with('error', 'This action requires multi-factor authentication, which is not set up on your account.');
        }

        // Action-scoped, not the shared window: see the docblock.
        if (! $stepUp->isFreshFor($request, StepUp::ACTION_EXPORT_BACKUP)) {
            $code = (string) $request->input('code', '');
            $password = (string) $request->input('password', '');

            $verified = false;

            if (MfaService::hasEnabledMfa(auth()->user()) && $code !== '') {
                $verified = $stepUp->verify($request, $code, StepUp::ACTION_EXPORT_BACKUP, [
                    'backup_id' => $backup->id,
                    'backup_name' => $backup->backup_name,
                ]);
            } elseif ($password !== '' && Hash::check($password, auth()->user()->password)) {
                $stepUp->markVerified($request, auth()->user(), StepUp::ACTION_EXPORT_BACKUP, [
                    'backup_id' => $backup->id,
                    'backup_name' => $backup->backup_name,
                ], 'password');
                $verified = true;
            }

            if (! $verified) {
                AuditLogger::log(
                    'Rejected readable backup export - step-up not satisfied',
                    'Security',
                    ['backup_id' => $backup->id, 'backup_name' => $backup->backup_name],
                    'Warning',
                    'Failed',
                    auth()->user()
                );

                return back()->with('error', 'Confirm this export with your MFA code or your password. A decrypted copy of the whole database is being released.');
            }
        }

        try {
            $dump = BackupService::readDump($backup);
        } catch (\Throwable $e) {
            report($e);

            return back()->with('error', 'This backup could not be read: '.$e->getMessage());
        }

        AuditLogger::log(
            "Exported readable database dump from backup: {$backup->backup_name}",
            'Administration',
            [
                'backup_id' => $backup->id,
                'archive_bytes' => $dump['archive_bytes'],
                'dump_bytes' => strlen($dump['sql']),
                'entries' => count($dump['entries']),
                'note' => 'Plaintext database dump released to an authenticated administrator.',
            ],
            'Warning',
            'Success',
            auth()->user()
        );

        $filename = str_replace(' ', '-', $backup->backup_name).'-READABLE.sql';

        return response($dump['sql'], 200, [
            'Content-Type' => 'application/sql',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            // A plaintext dump of every patient record must not sit in a proxy
            // cache or a browser disk cache on the way out.
            'Cache-Control' => 'no-store, no-cache, must-revalidate, private',
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
