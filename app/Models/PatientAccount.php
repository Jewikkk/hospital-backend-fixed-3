<?php

namespace App\Models;

use App\Notifications\PortalResetPassword;
use App\Notifications\PortalVerifyEmail;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * Patient Portal account.
 *
 * Deliberately NOT a staff User and NOT on the staff guard: the account
 * carries no role and can never satisfy a staff module check, so
 * authenticating as a patient cannot yield staff privileges. Record
 * access additionally requires status Active plus a staff-verified
 * patient_id link; Pending accounts see nothing.
 */
class PatientAccount extends Authenticatable
{
    use Notifiable;

    public const STATUS_PENDING = 'Pending';

    public const STATUS_ACTIVE = 'Active';

    public const STATUS_LOCKED = 'Locked';

    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class)->withTrashed();
    }

    /** Minimal email-verification contract (recovery runs on verified mail). */
    public function hasVerifiedEmail(): bool
    {
        return $this->email_verified_at !== null;
    }

    public function markEmailAsVerified(): bool
    {
        return $this->forceFill(['email_verified_at' => now()])->save();
    }

    public function getEmailForVerification(): string
    {
        return (string) $this->email;
    }

    /** Verification links must land on the portal route, never staff auth. */
    public function sendEmailVerificationNotification(): void
    {
        $this->notify(new PortalVerifyEmail);
    }

    /** Reset links must land on the portal route, never staff auth. */
    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new PortalResetPassword($token));
    }

    /** Verified, linked and unlocked: the only state that may see records. */
    public function canAccessRecords(): bool
    {
        return $this->status === self::STATUS_ACTIVE && $this->patient_id !== null;
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    /** MFA-ready hook. Unenforced at launch (password-first); the columns
     * exist so mandatory enrollment needs no migration later. */
    public function hasEnabledMfa(): bool
    {
        return $this->two_factor_confirmed_at !== null;
    }
}
