<?php

namespace App\Console\Commands;

use App\Models\MfaEmailCode;
use Illuminate\Console\Command;

/**
 * Prune expired/consumed MFA email OTP codes (no PII beyond hashes).
 */
class PruneMfaCodesCommand extends Command
{
    protected $signature = 'mfa:prune-codes {--dry-run : Count only, delete nothing}';

    protected $description = 'Delete consumed MFA email codes and codes expired >24h ago';

    public function handle(): int
    {
        $cutoff = now()->subDay();

        $query = MfaEmailCode::whereNotNull('consumed_at')
            ->orWhere('expires_at', '<', $cutoff);

        $count = (clone $query)->count();
        if ($count === 0) {
            $this->info('No MFA email codes to prune.');

            return self::SUCCESS;
        }

        if ((bool) $this->option('dry-run')) {
            $this->info("Would prune {$count} MFA email code(s).");

            return self::SUCCESS;
        }

        (clone $query)->delete();
        $this->info("Pruned {$count} MFA email code(s).");

        return self::SUCCESS;
    }
}
