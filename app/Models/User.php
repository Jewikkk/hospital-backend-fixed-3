<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

/**
 * NOTE: 'role' and 'status' are deliberately NOT fillable. Both control
 * data access, so they must only ever be set explicitly by trusted code
 * (RegisteredUserController forces safe defaults; AdminController must
 * set them via ->role = / ->status = , never via mass assignment) —
 * this closes a privilege-escalation path where a future controller
 * doing User::create($request->all()) could let a caller grant
 * themselves 'System Administrator'.
 */
#[Fillable(['name', 'email', 'password', 'emp_id', 'department', 'mfa', 'last_login_at'])]
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes;

    /**
     * The Role Permission Matrix, straight from the Security &
     * Administration > Users & Roles screen: 10 roles x 6 modules, each
     * cell one of self::FULL / self::READ / self::NONE.
     *
     * 'dashboard' is Full for every role (per the matrix) and isn't
     * route-gated — it's just documented here for completeness.
     *
     * @var array<string, array<string, string>>
     */
    public const FULL = 'full';

    public const READ = 'read';

    public const NONE = 'none';

    public const PERMISSIONS = [
        'System Administrator' => [
            'dashboard' => self::FULL, 'emr' => self::FULL, 'billing' => self::FULL,
            'claims' => self::FULL, 'analytics' => self::FULL, 'admin' => self::FULL,
        ],
        'Hospital Administrator' => [
            'dashboard' => self::FULL, 'emr' => self::FULL, 'billing' => self::FULL,
            'claims' => self::FULL, 'analytics' => self::FULL, 'admin' => self::NONE,
        ],
        'Medical Records Officer' => [
            'dashboard' => self::FULL, 'emr' => self::FULL, 'billing' => self::READ,
            'claims' => self::READ, 'analytics' => self::READ, 'admin' => self::NONE,
        ],
        'Billing Officer' => [
            'dashboard' => self::FULL, 'emr' => self::READ, 'billing' => self::FULL,
            'claims' => self::READ, 'analytics' => self::READ, 'admin' => self::NONE,
        ],
        'Cashier / Finance Officer' => [
            'dashboard' => self::FULL, 'emr' => self::READ, 'billing' => self::FULL,
            'claims' => self::READ, 'analytics' => self::READ, 'admin' => self::NONE,
        ],
        'Claims Officer' => [
            'dashboard' => self::FULL, 'emr' => self::READ, 'billing' => self::READ,
            'claims' => self::FULL, 'analytics' => self::READ, 'admin' => self::NONE,
        ],
        'Department Head' => [
            'dashboard' => self::FULL, 'emr' => self::READ, 'billing' => self::READ,
            'claims' => self::NONE, 'analytics' => self::FULL, 'admin' => self::NONE,
        ],
        'Physician' => [
            'dashboard' => self::FULL, 'emr' => self::FULL, 'billing' => self::NONE,
            'claims' => self::READ, 'analytics' => self::READ, 'admin' => self::NONE,
        ],
        'Nurse' => [
            'dashboard' => self::FULL, 'emr' => self::FULL, 'billing' => self::READ,
            'claims' => self::NONE, 'analytics' => self::NONE, 'admin' => self::NONE,
        ],
        'Data Analyst' => [
            'dashboard' => self::FULL, 'emr' => self::READ, 'billing' => self::READ,
            'claims' => self::NONE, 'analytics' => self::FULL, 'admin' => self::NONE,
        ],
        // Assigned automatically on self-registration. No module access
        // until a System Administrator reviews the account and assigns
        // one of the real roles above via Users & Roles.
        'Unassigned' => [
            'dashboard' => self::NONE, 'emr' => self::NONE, 'billing' => self::NONE,
            'claims' => self::NONE, 'analytics' => self::NONE, 'admin' => self::NONE,
        ],
    ];

    /**
     * Panel correction: the five user types the hospital defines, kept as a
     * grouping layer over the ten fine-grained permission roles above.
     *
     * Super Admin  System Administrator (full platform + security)
     * Admin        Hospital Administrator (operations, no security console)
     * Staff        clinical/finance/records/analytics roles
     * Doctor       Physician
     * Patient      patient portal account (PatientAccount, not a staff User)
     *
     * @var array<string,string>
     */
    public const USER_TYPE_SUPER_ADMIN = 'super_admin';

    public const USER_TYPE_ADMIN = 'admin';

    public const USER_TYPE_STAFF = 'staff';

    public const USER_TYPE_DOCTOR = 'doctor';

    public const USER_TYPE_PATIENT = 'patient';

    public const USER_TYPES = [
        self::USER_TYPE_SUPER_ADMIN => 'Super Admin',
        self::USER_TYPE_ADMIN => 'Admin',
        self::USER_TYPE_STAFF => 'Staff',
        self::USER_TYPE_DOCTOR => 'Doctor',
        self::USER_TYPE_PATIENT => 'Patient',
    ];

    /** Which user type each fine-grained role belongs to. */
    public const ROLE_USER_TYPES = [
        'System Administrator' => self::USER_TYPE_SUPER_ADMIN,
        'Hospital Administrator' => self::USER_TYPE_ADMIN,
        'Physician' => self::USER_TYPE_DOCTOR,
        'Patient' => self::USER_TYPE_PATIENT,
    ];

    /**
     * Account statuses allowed to authenticate into protected modules.
     * 'Pending' (post self-registration) and 'Locked' are held out by
     * EnsureUserIsActive middleware even though login itself still
     * succeeds, so an admin can review the account first.
     */
    public const ACTIVE_STATUSES = ['Active'];

    /**
     * Keep user_type in step with role without a second form field to
     * maintain. An explicitly supplied user_type wins (useful for imports or
     * corrections), otherwise the role decides.
     */
    protected static function booted(): void
    {
        static::saving(function (User $user): void {
            if (blank($user->user_type) || ($user->isDirty('role') && ! $user->isDirty('user_type'))) {
                $user->user_type = self::userTypeForRole($user->role);
            }
        });
    }

    public static function userTypeForRole(?string $role): string
    {
        return self::ROLE_USER_TYPES[$role] ?? self::USER_TYPE_STAFF;
    }

    public function userTypeLabel(): string
    {
        // Fall back to the role mapping for legacy rows (or a deploy where the
        // user_type migration has not run yet) so the admin table never shows
        // every account as Staff.
        $type = $this->user_type ?: self::userTypeForRole($this->role);

        return self::USER_TYPES[$type] ?? self::USER_TYPES[self::USER_TYPE_STAFF];
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'two_factor_confirmed_at' => 'datetime',
            'password' => 'hashed',
            'hr3_monitor_only' => 'boolean',
        ];
    }

    /** Real MFA state — the legacy `mfa` string is only a display label. */
    public function hasEnabledMfa(): bool
    {
        return $this->two_factor_confirmed_at !== null;
    }

    /**
     * This role's access level for a module: self::FULL, self::READ, or
     * self::NONE. Unknown role/module combinations fail safe to NONE.
     */
    public function moduleAccess(string $module): string
    {
        return self::PERMISSIONS[$this->role][$module] ?? self::NONE;
    }

    /**
     * Whether this user's role grants any access (Full or Read-only) to
     * the given module slug (emr | billing | claims | analytics | admin).
     */
    public function canAccessModule(string $module): bool
    {
        return $this->moduleAccess($module) !== self::NONE;
    }

    /**
     * Whether this user's role grants Full (edit/create/approve) access,
     * as opposed to Read-only viewing, to the given module.
     */
    public function canEditModule(string $module): bool
    {
        return $this->moduleAccess($module) === self::FULL;
    }

    public function isActive(): bool
    {
        return in_array($this->status, self::ACTIVE_STATUSES, true);
    }
}
