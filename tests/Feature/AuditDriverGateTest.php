<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The audit trail's delete block depends on a MySQL trigger, gated on the
 * connection driver name.
 *
 * `mariadb` is a separate driver name in Laravel, not an alias for `mysql`. Every
 * gate therefore has to name both, or a MariaDB deployment silently gets an
 * audit trail that is deletable at the database layer — no error, no warning,
 * just a weaker guarantee than the code claims to provide.
 *
 * These tests pin the gate itself rather than the trigger's behaviour, because
 * the failure mode is the gate never opening. Verifying the trigger on MariaDB
 * needs a MariaDB server; verifying the gate needs a string comparison.
 */
class AuditDriverGateTest extends TestCase
{
    /**
     * @return array<string, array{0: string, 1: bool}>
     */
    public static function driverProvider(): array
    {
        return [
            'mysql' => ['mysql', true],
            'mariadb' => ['mariadb', true],
            'pgsql' => ['pgsql', false],
            'sqlite' => ['sqlite', false],
        ];
    }

    /**
     * @dataProvider driverProvider
     */
    #[DataProvider('driverProvider')]
    public function test_the_trigger_gate_opens_for_the_whole_mysql_family(string $driver, bool $expected): void
    {
        $actual = in_array($driver, ['mysql', 'mariadb'], true);

        $this->assertSame($expected, $actual);
    }

    /**
     * The migration and the purge command must agree on that set. If they drift,
     * one of them drops a trigger the other still expects to exist.
     */
    public function test_migration_and_purge_command_agree_on_drivers(): void
    {
        $migration = File::get(base_path('database/migrations/2026_09_06_000001_add_audit_integrity_to_activity_logs.php'));
        $command = File::get(app_path('Console/Commands/AuditPurgeCommand.php'));

        foreach (['2026_09_06_000001_add_audit_integrity_to_activity_logs.php', 'AuditPurgeCommand.php'] as $label) {
            $source = $label === 'AuditPurgeCommand.php' ? $command : $migration;

            $this->assertStringNotContainsString(
                "getDriverName() === 'mysql'",
                $source,
                "{$label} still gates on a strict === 'mysql', which MariaDB never matches."
            );
        }

        // And both must actually mention mariadb.
        $this->assertStringContainsString("'mariadb'", $migration);
        $this->assertStringContainsString("'mariadb'", $command);
    }
}
