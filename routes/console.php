<?php

use App\Models\BackupSchedule;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Audit retention: 90d hot rows, 1yr JSON archives (hospital policy).
Schedule::command('audit:purge')->dailyAt('02:00');

// Backup retention: encrypted local backups per BackupSchedule.
// The earliest active schedule time drives the daily run; prune follows.
try {
    $earliest = BackupSchedule::where('status', 'Active')->orderBy('time')->value('time');
    Schedule::command('backup:run')->dailyAt($earliest ?: '01:00');
} catch (Throwable) {
    Schedule::command('backup:run')->dailyAt('01:00');
}
Schedule::command('backup:prune')->dailyAt('03:00');

// Morning digest for administrators (self-skips unless Daily Digest Email
// and Email Notifications are both ON in System Settings > Notifications).
Schedule::command('notifications:digest')->dailyAt('08:00');

// Temp-file purge honoring System Settings > Maintenance frequency.
Schedule::command('maintenance:prune-temp')->dailyAt('04:00');

// MFA email OTP hygiene: expired/consumed codes never linger.
Schedule::command('mfa:prune-codes')->dailyAt('04:30');

// Receivables aging: invoices whose due date has passed become Overdue.
// Runs just after midnight so "overdue today" reflects the new day.
Schedule::command('billing:refresh-overdue')->dailyAt('00:10');

// Scheduled reports: produces the artifacts whose next_run has arrived.
// next_run used to be written by the schedules form and read by nothing, so a
// "Monthly Financial Summary" sat Active forever and produced no report at all.
// Hourly rather than daily because a Daily schedule that only gets one pass a
// day is at the mercy of the window the scheduler happens to restart in.
Schedule::command('reports:run-due')->hourly();

// FIN-CORE GL: dispatch committed outbox rows. The command self-skips unless
// the integration is enabled; withoutOverlapping prevents a slow queue from
// dispatching the same row twice on the next scheduler tick.
Schedule::command('finance:push-gl')->everyMinute()->withoutOverlapping(5);

// HR3 (Performance & Development) account sync: pull administrator
// accounts into the pending-request queue. The command self-skips when
// HR3 sync is disabled/unconfigured, and the import is idempotent, so a
// 5-minute tick is safe; withoutOverlapping prevents a slow HR3 API from
// stacking overlapping pulls. The Users & Roles "Sync HR3" button runs
// the same code path on demand.
Schedule::command('hr3:sync-users')->everyFiveMinutes()->withoutOverlapping(10);

// Signed partner webhooks (e.g. EMRS clinical-document -> PatientCare):
// dispatch due outbox rows. Leaves rows untouched while disabled/unconfigured;
// withoutOverlapping prevents a slow queue from double-dispatching a row.
Schedule::command('integrations:push-webhooks')->everyMinute()->withoutOverlapping(5);
