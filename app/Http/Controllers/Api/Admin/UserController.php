<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreUserRequest;
use App\Http\Requests\Admin\UpdateUserRequest;
use App\Http\Resources\UserResource;
use App\Jobs\PushAccountToCoreHr;
use App\Models\User;
use App\Models\UserAccountRequest;
use App\Services\AuditLogger;
use App\Services\FleetSyncDispatcher;
use App\Services\Hr3SyncDispatcher;
use App\Services\SupplyChainSyncDispatcher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

/**
 * Users & Roles over the token API — the integration counterpart of the
 * Security & Administration > Users & Roles web console (AdminController).
 *
 * Same rules as the web screen: reuses the identical FormRequests
 * (validation + PasswordPolicy), sets role/status via forceFill — never
 * mass assignment (privilege-escalation guard, see the User model) — and
 * keeps the "last System Administrator" protections. Every write lands in
 * the same audit trail with the API actor attached.
 */
class UserController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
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

        return UserResource::collection(
            $query->orderBy('emp_id')->paginate(min($request->integer('per_page', 25), 100))
        );
    }

    public function show(Request $request, User $user): UserResource
    {
        $resource = UserResource::make($user);
        $resource->permissions = User::PERMISSIONS[$user->role] ?? [];

        return $resource;
    }

    /**
     * Create an account. Admin-created accounts are pre-approved (Active,
     * email pre-verified) — a System Administrator is vouching for them,
     * same as the web console.
     */
    public function store(StoreUserRequest $request, SupplyChainSyncDispatcher $supplyChain, Hr3SyncDispatcher $hr3, FleetSyncDispatcher $fleet): JsonResponse
    {
        $validated = $request->validated();

        // Account creation and (when the caller links one) closing a partner
        // account request happen atomically — same contract as the web
        // Add User form.
        [$user, $convertedRequest] = DB::transaction(function () use ($validated, $request) {
            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'emp_id' => $validated['emp_id'],
                'department' => $validated['department'],
                'password' => $validated['password'],
                'mfa' => 'Disabled',
            ]);

            // role/status/email_verified_at aren't mass-assignable (privilege-
            // escalation guard — see the User model) so set them explicitly via
            // forceFill, same as the seeder and AdminController::storeUser.
            $user->forceFill([
                'role' => $validated['role'],
                'status' => 'Active',
                'email_verified_at' => now(),
            ])->save();

            $convertedRequest = null;
            if (! empty($validated['account_request_id'])) {
                $convertedRequest = UserAccountRequest::where('id', $validated['account_request_id'])
                    ->where('status', UserAccountRequest::STATUS_PENDING)
                    ->lockForUpdate()
                    ->first();
                $convertedRequest?->convert($user, $request->user());
            }

            return [$user, $convertedRequest];
        });

        AuditLogger::log(
            "Created user account for {$user->name} ({$user->role}) via API",
            'Administration',
            ['email' => $user->email, 'role' => $user->role, 'emp_id' => $user->emp_id, 'department' => $user->department],
            'Info', 'Success', $request->user()
        );

        if ($convertedRequest) {
            AuditLogger::log(
                "Converted account request #{$convertedRequest->id} from {$convertedRequest->source} to user {$user->name}",
                'Administration',
                ['source' => $convertedRequest->source, 'external_ref' => $convertedRequest->external_ref],
                'Info', 'Success', $request->user()
            );
        }

        // Core HR sync — AFTER commit, best-effort. Failed pushes are
        // audited (see PushAccountToCoreHr::failed()) and re-pushable
        // with `php artisan corehr:repush <id>`.
        try {
            PushAccountToCoreHr::dispatch(
                $user->id,
                $convertedRequest?->id,
                $request->user()->id,
                $convertedRequest?->source ?? 'manual',
                $convertedRequest?->external_ref,
                $convertedRequest?->created_at?->toIso8601String(),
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

        // Supply Chain (LOG1) sync — AFTER commit, best-effort.
        $supplyChain->created($user, $request->user(), $convertedRequest?->external_ref);

        // HR3 sync — AFTER commit, best-effort (same contract as web).
        $hr3->created($user, $request->user());

        // Fleet Management (LOG2) sync — AFTER commit, best-effort.
        $fleet->created($user, $request->user(), $convertedRequest?->source === 'fleet' ? $convertedRequest->external_ref : null);

        $resource = UserResource::make($user->fresh());
        $resource->permissions = User::PERMISSIONS[$user->role] ?? [];

        return $resource->response()->setStatusCode(201);
    }

    /**
     * Update name/contact fields and/or the role. user_type follows the
     * role automatically (User::booted saving hook).
     */
    public function update(UpdateUserRequest $request, User $user, SupplyChainSyncDispatcher $supplyChain, Hr3SyncDispatcher $hr3, FleetSyncDispatcher $fleet): JsonResponse|UserResource
    {
        $validated = $request->validated();

        // Guard: don't let the last System Administrator demote themself
        // (or be demoted) and lock everyone out of Administration — same
        // rule as the web console.
        if (! $user->hr3_monitor_only
            && $user->role === 'System Administrator'
            && $validated['role'] !== 'System Administrator'
            && User::where('role', 'System Administrator')->where('hr3_monitor_only', false)->count() <= 1) {
            return response()->json([
                'message' => 'At least one System Administrator must remain.',
                'errors' => ['role' => ['At least one System Administrator must remain.']],
            ], 422);
        }

        $user->update([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'emp_id' => $validated['emp_id'],
            'department' => $validated['department'],
        ]);
        $user->forceFill(['role' => $validated['role']])->save();

        AuditLogger::log(
            "Updated user account for {$user->name} (role: {$user->role}) via API",
            'Administration',
            ['email' => $user->email, 'new_role' => $validated['role'], 'department' => $validated['department']],
            'Info', 'Success', $request->user()
        );

        $supplyChain->updated($user, $request->user());
        $hr3->updated($user, $request->user());
        $fleet->updated($user, $request->user());

        $resource = UserResource::make($user->fresh());
        $resource->permissions = User::PERMISSIONS[$user->role] ?? [];

        return $resource;
    }

    /**
     * Lock/unlock an account (Active <-> Locked). A Locked account keeps
     * its session but is held out of protected modules by EnsureUserIsActive.
     */
    public function toggleLock(Request $request, User $user, SupplyChainSyncDispatcher $supplyChain, Hr3SyncDispatcher $hr3, FleetSyncDispatcher $fleet): JsonResponse|UserResource
    {
        if (! $request->user()->canEditModule('admin')) {
            abort(403, 'You do not have permission to manage users.');
        }
        abort_if($user->id === $request->user()->id, 403, 'You cannot lock your own account.');
        // HR3 monitor-only records may be lock/unlocked here to control
        // their HR3-side login (see PushUserToHr3).

        $newStatus = $user->status === 'Locked' ? 'Active' : 'Locked';

        // Defense-in-depth for matrix evolution: never leave the system
        // without an active System Administrator.
        if ($newStatus === 'Locked' && ! $user->hr3_monitor_only && $user->role === 'System Administrator'
            && User::where('role', 'System Administrator')->where('hr3_monitor_only', false)->where('status', 'Active')->count() <= 1) {
            return response()->json([
                'message' => 'At least one active System Administrator must remain.',
                'errors' => ['status' => ['At least one active System Administrator must remain.']],
            ], 422);
        }

        $user->forceFill(['status' => $newStatus])->save();

        AuditLogger::log(
            ($newStatus === 'Locked' ? 'Locked' : 'Unlocked')." user account {$user->name} via API",
            'Administration',
            ['target_email' => $user->email, 'new_status' => $newStatus],
            $newStatus === 'Locked' ? 'Warning' : 'Info', 'Success', $request->user()
        );

        $supplyChain->statusChanged($user, $request->user());
        $hr3->statusChanged($user, $request->user());
        $fleet->statusChanged($user, $request->user());

        return UserResource::make($user->fresh());
    }
}
