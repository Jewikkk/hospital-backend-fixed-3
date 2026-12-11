<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * An account-creation request pushed by a partner system (SPRS / IBMS / Core HR)
 * over POST /api/account-requests. Requests are DATA ONLY: the partner
 * can never create a user — the ingest token carries no module access and
 * the account itself is only created when a System Administrator reviews
 * the request on Users & Roles and submits the Add User form.
 *
 * Lifecycle: Pending → Converted (admin created the account) or →
 * Dismissed (admin declined it). Converted/Dismissed rows keep the
 * reviewed_by/reviewed_at trail; nothing is hard-deleted.
 */
class UserAccountRequest extends Model
{
    public const STATUS_PENDING = 'Pending';

    public const STATUS_CONVERTED = 'Converted';

    public const STATUS_DISMISSED = 'Dismissed';

    /**
     * The fixed set of integration sources allowed to push requests, matching
     * the machine-token integrations in docs/defense (SPRS → EMRS, IBMS →
     * BDMS) plus 'corehr' for the Core HR account-sync loop (see
     * docs/integration/corehr-account-sync.md). 'manual' is never accepted
     * over the wire — it is the marker for accounts created by hand in the
     * admin console.
     *
     * @var list<string>
     */
    public const SOURCES = ['sprs', 'ibms', 'corehr', 'supplychain', 'hr3', 'fleet'];

    /**
     * Sanctum ability that unlocks the ingest endpoint. Deliberately not
     * `module:admin`: a token holding only this ability can push requests
     * but can never create, update or lock user accounts.
     */
    public const ABILITY_INGEST = 'account-requests:ingest';

    protected $fillable = [
        'source', 'external_ref', 'name', 'email', 'emp_id',
        'department', 'suggested_role', 'payload',
    ];

    /** @var array<string, string> */
    protected $attributes = [
        'status' => self::STATUS_PENDING,
    ];

    /** @var array<string, string> */
    protected $casts = [
        'payload' => 'array',
        'reviewed_at' => 'datetime',
    ];

    /** @param  Builder<self>  $query  @return Builder<self> */
    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PENDING);
    }

    /** The user account this request became, once converted. */
    public function convertedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'converted_user_id');
    }

    /** The admin who converted or dismissed the request. */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /**
     * Close the loop after an account is created from this request. Only a
     * still-Pending request converts (the caller re-checks inside the same
     * transaction), so a double-submit or an already-dismissed request can
     * never be silently re-linked.
     */
    public function convert(User $createdUser, ?User $actor = null): void
    {
        $this->forceFill([
            'status' => self::STATUS_CONVERTED,
            'converted_user_id' => $createdUser->id,
            'reviewed_by' => $actor?->id,
            'reviewed_at' => now(),
        ])->save();

        // A pulled LOG1 account already exists on their side. Remember its
        // id on the user so later HIMS changes PATCH that same record
        // instead of creating a duplicate via POST /users.
        if ($this->source === 'supplychain' && $createdUser->supplychain_user_id === null) {
            $raw = $this->payload;
            $externalId = is_array($raw) ? ($raw['external_id'] ?? $raw['userId'] ?? null) : null;
            // A pulled LOG1 staff row carries its own id. A queued account
            // request (AR-...) is not yet a LOG1 user — do not store it as
            // one; POST /users will create the account and return external_id.
            if ($externalId === null && is_array($raw) && isset($raw['id'])
                && ! str_starts_with((string) $raw['id'], 'AR-')) {
                $externalId = $raw['id'];
            }
            if ($externalId === null && str_starts_with((string) $this->external_ref, 'SUPPLY-')) {
                $externalId = substr((string) $this->external_ref, 7);
            }
            if ($externalId !== null && $externalId !== '' && ! str_starts_with((string) $externalId, 'AR-')) {
                $createdUser->forceFill(['supplychain_user_id' => (string) $externalId])->saveQuietly();
            }
        }

        // Same linking for a pulled LOG2 (Fleet) account: it already exists
        // on their side (roster pull, external_ref='FLEET-<id>'). A queued
        // account request (AR-...) is not yet a LOG2 user — POST /users
        // creates it and PushUserToFleet stores the returned external_id.
        if ($this->source === 'fleet' && $createdUser->fleet_user_id === null) {
            $raw = $this->payload;
            $externalId = is_array($raw) ? ($raw['external_id'] ?? $raw['userId'] ?? null) : null;
            if ($externalId === null && is_array($raw) && isset($raw['id'])
                && ! str_starts_with((string) $raw['id'], 'AR-')) {
                $externalId = $raw['id'];
            }
            if ($externalId === null && str_starts_with((string) $this->external_ref, 'FLEET-')) {
                $externalId = substr((string) $this->external_ref, 6);
            }
            if ($externalId !== null && $externalId !== '' && ! str_starts_with((string) $externalId, 'AR-')) {
                $createdUser->forceFill(['fleet_user_id' => (string) $externalId])->saveQuietly();
            }
        }

        // Same linking for a pulled HR3 account: it already exists on the
        // HR3 side, so remember its id. Pulled HR3 accounts are
        // MONITOR-ONLY in HIMS (phase 1): the person logs in to HR3, not
        // HIMS, so the converted record gets an unknowable random
        // password and the hr3_monitor_only flag (middleware holds these
        // out regardless of status). Their local status mirrors the
        // desired HR3 state (Active initially) so a HIMS administrator
        // controls the HR3 login via Lock/Archive — PushUserToHr3 syncs
        // only that status for monitor-only records. A future phase-2
        // account-request queue entry (AR-... ref) is not yet an HR3
        // user and will convert normally.
        if ($this->source === 'hr3' && $createdUser->hr3_user_id === null) {
            $raw = $this->payload;
            $externalId = is_array($raw) ? ($raw['external_id'] ?? $raw['id'] ?? null) : null;
            if ($externalId === null && str_starts_with((string) $this->external_ref, 'HR3-')) {
                $externalId = substr((string) $this->external_ref, 4);
            }
            if ($externalId !== null && $externalId !== '') {
                $isPulledAccount = ! str_starts_with((string) $this->external_ref, 'AR-')
                    && ! (is_array($raw) && isset($raw['id']) && str_starts_with((string) $raw['id'], 'AR-'));

                $updates = ['hr3_user_id' => (string) $externalId];
                if ($isPulledAccount) {
                    // Status stays as created (Active = HR3 active); the
                    // random password + monitor flag + middleware keep
                    // this record out of HIMS authentication entirely.
                    $updates += [
                        'hr3_monitor_only' => true,
                        'password' => Str::random(64),
                    ];
                }
                $createdUser->forceFill($updates)->saveQuietly();
            }
        }
    }
}
