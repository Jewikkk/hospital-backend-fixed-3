<?php

namespace App\Console\Commands;

use App\Jobs\PushAccountToCoreHr;
use App\Models\User;
use App\Models\UserAccountRequest;
use Illuminate\Console\Command;

/**
 * Re-push a user's account-creation details to Core HR (e.g. after an
 * outage, after the Core HR team finishes their endpoint, or to backfill).
 *
 * Runs SYNCHRONOUSLY so it works even on deployments without a queue
 * worker; the job itself writes the audit trail either way. Runs the real
 * dispatch path — there is no separate "simulation".
 */
class RepushToCoreHrCommand extends Command
{
    protected $signature = 'corehr:repush {user : User id or email to re-push}';

    protected $description = 'Re-push a user account to Core HR (account stays in HIMS; retrying the sync is safe)';

    public function handle(): int
    {
        $argument = trim((string) $this->argument('user'));
        $user = is_numeric($argument)
            ? User::find((int) $argument)
            : User::where('email', $argument)->first();

        if (! $user) {
            $this->error("No user found for [{$argument}].");

            return self::FAILURE;
        }

        // Prefer the origin request (if this account was created from a
        // partner push) so Core HR receives the same correlation ids —
        // otherwise treat it as a manual account.
        $request = UserAccountRequest::where('converted_user_id', $user->id)
            ->latest('id')
            ->first();

        $reviewedBy = $request?->reviewed_by;

        $this->info("Pushing {$user->name} ({$user->emp_id}) to Core HR (source: ".($request?->source ?? 'manual').')…');

        try {
            // dispatchSync — works with and without a queue worker.
            PushAccountToCoreHr::dispatchSync(
                $user->id,
                $request?->id,
                $reviewedBy,
                $request?->source ?? 'manual',
                $request?->external_ref,
                $request?->created_at?->toIso8601String(),
                $request?->reviewed_at?->toIso8601String() ?? now()->toIso8601String(),
            );
        } catch (\Throwable $e) {
            $this->error('Core HR push failed: '.$e->getMessage());
            $this->warn('See Activity Logs (Administration) for the failure entry — re-runnable anytime.');

            return self::FAILURE;
        }

        $this->info('Done — check Activity Logs (Administration) for the outcome.');

        return self::SUCCESS;
    }
}
