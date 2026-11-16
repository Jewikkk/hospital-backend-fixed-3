<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Services\DatabaseDumpService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PDO;
use Tests\TestCase;

/**
 * DatabaseDumpService::dumpViaPdo + restoreViaPdo must round-trip schema and
 * data without any client binary — that is the whole reason the service
 * exists: managed containers (HostForge) ship neither mysqldump nor mysql.
 */
class DatabaseDumpRoundTripTest extends TestCase
{
    use RefreshDatabase;

    public function test_sqlite_dump_rebuilds_schema_and_data_in_an_empty_database(): void
    {
        User::factory()->create(['name' => 'Dump Roundtrip Admin', 'email' => 'dump.roundtrip@example.test']);
        Setting::create([
            'setting_key' => 'dump_roundtrip_check',
            // Quotes, doubled quotes, double quotes, backslash and a newline —
            // the values that break naive dump/restore implementations.
            'setting_value' => "it survives; quotes '' \"double\" backslash \\ newline\nhere",
        ]);

        $usersBefore = DB::table('users')->count();
        $settingsBefore = DB::table('settings')->count();

        $dump = DatabaseDumpService::dumpViaPdo();
        $this->assertStringContainsString('CREATE TABLE', $dump);
        $this->assertStringContainsString('dump_roundtrip_check', $dump);

        // Replay the dump into a second, completely empty in-memory database —
        // the same no-binaries restore path production uses. (The dump itself
        // starts with PRAGMA foreign_keys=OFF, which only takes effect outside
        // a transaction — a fresh connection gives it exactly that.)
        config(['database.connections.sqlite_restore' => config('database.connections.sqlite')]);
        DB::purge('sqlite_restore');
        DatabaseDumpService::restoreViaPdo($dump, 'sqlite_restore');
        $restored = DB::connection('sqlite_restore');

        $this->assertSame($usersBefore, $restored->table('users')->count());
        $this->assertSame($settingsBefore, $restored->table('settings')->count());
        $this->assertSame(
            "it survives; quotes '' \"double\" backslash \\ newline\nhere",
            (string) $restored->table('settings')->where('setting_key', 'dump_roundtrip_check')->value('setting_value')
        );
        $this->assertTrue(
            $restored->table('users')->where('email', 'dump.roundtrip@example.test')->exists()
        );
    }

    /**
     * The MySQL generator + statement splitter against a real server, on a
     * throwaway database so the developer's local data is never touched.
     * Skips automatically when no MySQL/MariaDB is reachable.
     */
    public function test_mysql_pure_php_dump_round_trip_on_a_throwaway_database(): void
    {
        $config = config('database.connections.mysql');

        try {
            $server = new PDO(
                'mysql:host='.$config['host'].';port='.($config['port'] ?? 3306).';charset=utf8mb4',
                (string) $config['username'],
                (string) $config['password'],
                [PDO::ATTR_TIMEOUT => 3, PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
            );
        } catch (\PDOException $e) {
            $this->markTestSkipped('No reachable MySQL/MariaDB server: '.$e->getMessage());
        }

        $database = 'hims_dump_roundtrip_'.bin2hex(random_bytes(4));

        try {
            try {
                $server->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
            } catch (\PDOException $e) {
                $this->markTestSkipped('Cannot create a throwaway database: '.$e->getMessage());
            }

            config(['database.connections.mysql_dump_test' => array_merge($config, ['database' => $database])]);
            DB::purge('mysql_dump_test');
            $conn = DB::connection('mysql_dump_test');

            $conn->statement(
                'CREATE TABLE `roundtrip_demo` ('
                .'`id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,'
                .'`name` VARCHAR(191) NOT NULL,'
                .'`note` TEXT NULL,'
                .'`amount` DECIMAL(10,2) NULL,'
                .'`created` DATETIME NULL'
                .') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
            );

            $quote = fn (string $value) => $conn->getPdo()->quote($value);
            $conn->statement(
                'INSERT INTO `roundtrip_demo` (`name`, `note`, `amount`, `created`) VALUES ('
                .$quote("O'Brien \"double\" \\backslash\ndone").', '
                .$quote("emoji 🏥 stays intact;\nsecond line").', 123.45, "2026-11-16 08:30:00")'
            );

            $dump = DatabaseDumpService::dumpViaPdo('mysql_dump_test');
            $this->assertStringContainsString('CREATE TABLE `roundtrip_demo`', $dump);

            // Rebuild from the dump alone (forced PDO path — no client binary).
            $conn->statement('DROP TABLE `roundtrip_demo`');
            DatabaseDumpService::restoreViaPdo($dump, 'mysql_dump_test');

            $row = (object) $conn->table('roundtrip_demo')->first();
            $this->assertSame("O'Brien \"double\" \\backslash\ndone", $row->name);
            $this->assertSame("emoji 🏥 stays intact;\nsecond line", $row->note);
            $this->assertSame('123.45', (string) $row->amount);
            $this->assertSame('2026-11-16 08:30:00', $row->created);
        } finally {
            $server->exec('DROP DATABASE IF EXISTS `'.$database.'`');
        }
    }
}
