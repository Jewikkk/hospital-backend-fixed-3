<?php

namespace App\Console\Commands;

use App\Mail\DailyDigest;
use App\Services\NotificationSettings;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

/**
 * Morning digest for administrators. Skips silently unless System
 * Settings > Notifications has both Daily Digest Email and Email
 * Notifications ON (digest() already requires both).
 */
class SendDailyDigestCommand extends Command
{
    protected $signature = 'notifications:digest';

    protected $description = 'Email administrators the morning activity digest';

    public function handle(): int
    {
        if (! NotificationSettings::digest()) {
            $this->info('Daily digest is disabled in System Settings > Notifications.');

            return self::SUCCESS;
        }

        $recipients = NotificationSettings::adminEmails();
        if ($recipients === []) {
            $this->info('Daily digest skipped: no administrator email addresses found.');

            return self::SUCCESS;
        }

        $summary = NotificationSettings::digestSummary();

        try {
            foreach ($recipients as $email) {
                Mail::to($email)->send(new DailyDigest($summary));
            }
        } catch (\Throwable $e) {
            report($e);
            $this->error('Daily digest failed: ' . $e->getMessage());

            return self::FAILURE;
        }

        $this->info('Daily digest sent to ' . count($recipients) . ' administrator(s).');

        return self::SUCCESS;
    }
}
