<?php

namespace App\Console\Commands;

use App\Jobs\PushUserToSupplyChain;
use App\Models\User;
use Illuminate\Console\Command;

/**
 * Re-send a user to Supply Chain after an outage or a config change.
 *
 * Runs synchronously so it works without a queue worker. Re-runnable: a
 * user that already has a LOG1 id is PATCHed, never duplicated.
 */
class RepushToSupplyChainCommand extends Command
{
    protected $signature = 'supplychain:repush
                            {user : HIMS user id or email}
                            {--event=updated : created|updated|status|archived}';

    protected $description = 'Re-push a HIMS user to Supply Chain (LOG1)';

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

        $this->info("Pushing {$user->name} ({$user->emp_id}) to Supply Chain as '{$event}'…");

        try {
            PushUserToSupplyChain::dispatchSync($user->id, $event);
        } catch (\Throwable $e) {
            $this->error('Supply Chain push failed: '.$e->getMessage());
            $this->warn('See Activity Logs (Administration) — re-runnable anytime.');

            return self::FAILURE;
        }

        $this->info('Done — check Activity Logs (Administration) for the outcome.');

        return self::SUCCESS;
    }
}
