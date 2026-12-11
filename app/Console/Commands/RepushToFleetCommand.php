<?php

namespace App\Console\Commands;

use App\Jobs\PushUserToFleet;
use App\Models\User;
use Illuminate\Console\Command;

/**
 * Re-send a user to Fleet Management after an outage or a config change.
 *
 * Runs synchronously so it works without a queue worker. Re-runnable: a
 * user that already has a LOG2 id is PATCHed, never duplicated.
 */
class RepushToFleetCommand extends Command
{
    protected $signature = 'fleet:repush
                            {user : HIMS user id or email}
                            {--event=updated : created|updated|status|archived}';

    protected $description = 'Re-push a HIMS user to Fleet Management (LOG2)';

    public function handle(): int
    {
        $argument = trim((string) $this->argument('user'));
        $user = is_numeric($argument)
            ? User::withTrashed()->find((int) $argument)
            : User::withTrashed()->where('email', $argument)->first();

        if (! $user) {
            $this->error("No user found for [{$argument}].");

            return self::FAILURE;
        }

        $event = (string) $this->option('event');
        if (! in_array($event, ['created', 'updated', 'status', 'archived'], true)) {
            $this->error('Invalid --event. Use created, updated, status or archived.');

            return self::FAILURE;
        }

        $this->info("Pushing {$user->name} ({$user->emp_id}) to Fleet Management as '{$event}'…");

        try {
            PushUserToFleet::dispatchSync($user->id, $event);
        } catch (\Throwable $e) {
            $this->error('Fleet Management push failed: '.$e->getMessage());
            $this->warn('See Activity Logs (Administration) — re-runnable anytime.');

            return self::FAILURE;
        }

        $this->info('Done — check Activity Logs (Administration) for the outcome.');

        return self::SUCCESS;
    }
}
