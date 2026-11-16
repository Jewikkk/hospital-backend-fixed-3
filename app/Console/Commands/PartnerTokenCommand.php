<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Models\UserAccountRequest;
use App\Services\AuditLogger;
use Illuminate\Console\Command;

/**
 * Mint the ingest-only token for a partner service account (SPRS / IBMS).
 *
 * The login endpoint (POST /api/token) issues tokens carrying only
 * `module:...` abilities — right for human staff, useless for a partner
 * that must push account-creation requests but hold zero module access.
 * This command creates the one token an integration needs: a Sanctum
 * token with a single ability, `account-requests:ingest`, which unlocks
 * POST /api/account-requests and nothing else.
 *
 * Run once per partner system and hand the printed value over securely
 * (it is shown only this once). Re-run for a fresh token; revoke old ones
 * with --revoke.
 */
class PartnerTokenCommand extends Command
{
    protected $signature = 'partner:token
                            {email : Email of the Active service account the partner will authenticate as}
                            {--revoke : Revoke all existing tokens for the account before minting}';

    protected $description = 'Mint an ingest-only account-requests token for a partner service account (SPRS/IBMS)';

    public function handle(): int
    {
        $email = trim((string) $this->argument('email'));
        $user = User::where('email', $email)->first();

        if (! $user) {
            $this->error("No account found for {$email}.");

            return self::FAILURE;
        }

        if ($user->trashed()) {
            $this->error("The account for {$email} is archived. Restore it first.");

            return self::FAILURE;
        }

        if ($user->status !== 'Active') {
            $this->error("The account for {$email} is {$user->status}; only Active accounts can authenticate.");

            return self::FAILURE;
        }

        if ($this->option('revoke')) {
            $revoked = $user->tokens()->delete();
            $this->info("Revoked {$revoked} existing token(s) for {$email}.");
        }

        $token = $user->createToken('partner:'.now()->format('Y-m-d His'), [UserAccountRequest::ABILITY_INGEST]);

        AuditLogger::log(
            "Minted partner ingest token for {$user->email}",
            'Administration',
            ['partner_account' => $user->email, 'ability' => UserAccountRequest::ABILITY_INGEST],
            'Warning', 'Success', null
        );

        $this->info("Partner ingest token for {$user->email} (ability: ".UserAccountRequest::ABILITY_INGEST.'):');
        $this->line($token->plainTextToken);
        $this->newLine();
        $this->warn('Shown once — store it now. The token can push POST /api/account-requests and nothing else.');

        return self::SUCCESS;
    }
}
