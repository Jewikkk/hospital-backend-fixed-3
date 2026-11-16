<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use PDO;
use RuntimeException;

/**
 * Database dump and restore that survive a container without client tools.
 *
 * The Admin "Run Backup"/"Restore" actions and `backup:run` used to
 * hard-require mysqldump/mysql on PATH — fine on a Laragon dev box with
 * MYSQLDUMP_PATH configured, fatal on a managed container (HostForge) that
 * ships neither binary ("Backup failed: mysqldump not found ... sh: exec:
 * mysqldump: not found").
 *
 * Strategy: probe for mysqldump/mariadb-dump (and mysql/mariadb on restore);
 * when no binary answers, produce/consume the dump through PHP's PDO instead.
 * The PDO dump is deliberately plain — one statement per ";\n", no
 * conditional-comment noise, no DELIMITER blocks — so the PDO restore can
 * replay it by splitting on statement boundaries without a shell parser.
 */
class DatabaseDumpService
{
    /** Rows bundled into a single INSERT statement (keeps dumps compact). */
    private const INSERT_BATCH = 100;

    // ------------------------------------------------------------------
    // Dump
    // ------------------------------------------------------------------

    /**
     * Dump the given (default: default) connection. MySQL-family connections
     * prefer a mysqldump/mariadb-dump binary; anything else — or a container
     * without the binaries — uses the pure-PHP dump.
     */
    public static function dump(?string $connection = null): string
    {
        $conn = DB::connection($connection);
        $driver = $conn->getDriverName();

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            $binary = self::findDumpBinary();
            if ($binary !== null) {
                return self::dumpViaBinary($binary, $connection);
            }

            Log::warning('backup: no mysqldump/mariadb-dump on this machine — using the pure-PHP PDO dump');
        } elseif ($driver !== 'sqlite') {
            throw new RuntimeException(
                "DatabaseDumpService supports mysql/mariadb/sqlite connections; the '{$driver}' driver has no dump path."
            );
        }

        return self::dumpViaPdo($connection);
    }

    /**
     * First runnable dump binary among MYSQLDUMP_PATH, mysqldump and
     * mariadb-dump (MariaDB images ship the mariadb-* names; the legacy
     * mysqldump alias is not always linked).
     */
    public static function findDumpBinary(): ?string
    {
        $candidates = array_values(array_filter([
            env('MYSQLDUMP_PATH') ?: null,
            'mysqldump',
            'mariadb-dump',
        ]));

        foreach ($candidates as $candidate) {
            try {
                $probe = Process::timeout(10)->run([$candidate, '--version']);
            } catch (\Throwable) {
                continue; // cannot even be launched — treat as missing
            }

            if ($probe->successful()) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * Pure-PHP dump of the current connection — no external binaries.
     */
    public static function dumpViaPdo(?string $connection = null): string
    {
        $driver = DB::connection($connection)->getDriverName();

        return in_array($driver, ['mysql', 'mariadb'], true)
            ? self::dumpMySqlViaPdo($connection)
            : self::dumpSqliteViaPdo($connection);
    }

    /**
     * Dump via mysqldump/mariadb-dump. Kept byte-for-byte compatible with the
     * original inline implementation (single transaction, routines, triggers,
     * credentials through --defaults-extra-file, localhost retry).
     */
    private static function dumpViaBinary(string $binary, ?string $connection = null): string
    {
        $conn = DB::connection($connection);
        $host = (string) ($conn->getConfig('host') ?? '127.0.0.1');
        $port = (int) ($conn->getConfig('port') ?? 3306);
        $database = (string) $conn->getDatabaseName();
        $username = (string) ($conn->getConfig('username') ?? '');
        $password = (string) ($conn->getConfig('password') ?? '');

        if (! preg_match('/^[A-Za-z0-9_.-]+$/', $host) || $port < 1 || $port > 65535
            || ! preg_match('/^[A-Za-z0-9_$-]+$/', $database)) {
            throw new RuntimeException('Invalid MySQL connection settings (host/port/database). Check .env DB_HOST/DB_PORT/DB_DATABASE.');
        }

        // SECURITY: credentials go through --defaults-extra-file, never argv.
        $defaultsFile = tempnam(sys_get_temp_dir(), 'hims_db_');
        File::put($defaultsFile, "[mysqldump]\nuser={$username}\npassword={$password}\n");
        @chmod($defaultsFile, 0600);

        // On some web SAPIs the TCP provider fails for 127.0.0.1 but
        // localhost resolves differently — retry once before giving up.
        $attempts = [];
        $output = null;
        foreach (array_values(array_unique([$host, 'localhost'])) as $tryHost) {
            $result = Process::env(self::childEnv())->timeout(1800)->run([
                $binary,
                "--defaults-extra-file={$defaultsFile}",
                "--host={$tryHost}",
                "--port={$port}",
                '--single-transaction',
                '--routines',
                '--triggers',
                $database,
            ]);
            File::delete($defaultsFile);

            if ($result->successful()) {
                $output = $result->output();
                break;
            }

            $attempts[] = $tryHost.': exit '.$result->exitCode().' '.mb_substr(trim($result->errorOutput().' '.$result->output()), 0, 300);
        }

        if ($output === null) {
            $detail = implode(' | ', $attempts);
            Log::error('backup:mysqldump failed', ['detail' => mb_substr($detail, -2000), 'database' => $database]);
            throw new RuntimeException('mysqldump failed: '.mb_substr($detail !== '' ? $detail : 'no output — is MySQL running and DB_DATABASE correct?', 0, 500));
        }

        return $output;
    }

    /**
     * MySQL/MariaDB dump through PDO: DROP+CREATE per table (server-generated
     * DDL via SHOW CREATE TABLE) plus batched, fully quoted INSERTs.
     */
    private static function dumpMySqlViaPdo(?string $connection = null): string
    {
        $conn = DB::connection($connection);
        $pdo = $conn->getPdo();
        $database = (string) $conn->getDatabaseName();

        $out = self::header();
        $out .= "SET NAMES utf8mb4;\n";
        $out .= "SET FOREIGN_KEY_CHECKS=0;\n";

        $tables = $pdo
            ->query(
                'SELECT table_name FROM information_schema.tables '
                .'WHERE table_schema = '.$pdo->quote($database)." AND table_type = 'BASE TABLE' "
                .'ORDER BY table_name'
            )
            ->fetchAll(PDO::FETCH_COLUMN);

        foreach ($tables as $table) {
            $identifier = self::backtick((string) $table);

            $out .= 'DROP TABLE IF EXISTS '.$identifier.";\n";

            $create = $pdo->query('SHOW CREATE TABLE '.$identifier)->fetch(PDO::FETCH_ASSOC);
            if ($create === false || ! isset($create['Create Table'])) {
                throw new RuntimeException("Could not read schema for table {$table}.");
            }
            $out .= rtrim((string) $create['Create Table'], " \t\n\r;").";\n";

            $out .= self::insertsFor($connection, $identifier, 'SELECT * FROM '.$identifier);
        }

        $out .= "SET FOREIGN_KEY_CHECKS=1;\n";

        return $out;
    }

    /**
     * SQLite dump through PDO (schema from sqlite_master + all rows). Lets the
     * test suite exercise the exact dump/restore round trip in memory.
     */
    private static function dumpSqliteViaPdo(?string $connection = null): string
    {
        $pdo = DB::connection($connection)->getPdo();

        $out = self::header();
        $out .= "PRAGMA foreign_keys=OFF;\n";

        $tables = $pdo
            ->query(
                "SELECT name, sql FROM sqlite_master WHERE type = 'table' "
                ."AND name NOT LIKE 'sqlite_%' ORDER BY name"
            )
            ->fetchAll(PDO::FETCH_ASSOC);

        foreach ($tables as $table) {
            $identifier = '"'.str_replace('"', '""', (string) $table['name']).'"';

            $out .= 'DROP TABLE IF EXISTS '.$identifier.";\n";
            $out .= rtrim((string) $table['sql'], " \t\n\r;").";\n";

            $out .= self::insertsFor($connection, $identifier, 'SELECT * FROM '.$identifier);
        }

        $out .= "PRAGMA foreign_keys=ON;\n";

        return $out;
    }

    /**
     * Stream a table's rows as batched INSERT statements. NULLs, integers,
     * floats and booleans are emitted literally; everything else goes through
     * PDO::quote so strings, embedded quotes, newlines and binary bytes survive.
     */
    private static function insertsFor(?string $connection, string $identifier, string $select): string
    {
        $pdo = DB::connection($connection)->getPdo();
        $statement = $pdo->query($select);

        $out = '';
        $columns = null;
        $prefix = null;
        $buffer = [];

        while ($row = $statement->fetch(PDO::FETCH_ASSOC)) {
            if ($columns === null) {
                $escaped = [];
                foreach (array_keys($row) as $column) {
                    $escaped[] = '`'.str_replace('`', '``', (string) $column).'`';
                }
                $columns = implode(', ', $escaped);
                $prefix = 'INSERT INTO '.$identifier.' ('.$columns.') VALUES ';
            }

            $buffer[] = '('.implode(', ', array_map(fn ($value) => self::quoteValue($value, $pdo), $row)).')';

            if (count($buffer) >= self::INSERT_BATCH) {
                $out .= $prefix.implode(', ', $buffer).";\n";
                $buffer = [];
            }
        }

        if ($buffer !== []) {
            $out .= $prefix.implode(', ', $buffer).";\n";
        }

        return $out;
    }

    private static function quoteValue(mixed $value, PDO $pdo): string
    {
        if ($value === null) {
            return 'NULL';
        }

        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        return $pdo->quote((string) $value);
    }

    private static function backtick(string $identifier): string
    {
        return '`'.str_replace('`', '``', $identifier).'`';
    }

    private static function header(): string
    {
        return "-- HIMS database dump\n"
            .'-- Generated by DatabaseDumpService (pure PHP, no client binaries)'."\n"
            .'-- Generated at '.now()->toDateTimeString()."\n";
    }

    // ------------------------------------------------------------------
    // Restore
    // ------------------------------------------------------------------

    /**
     * Restore the given SQL dump. MySQL-family connections prefer the
     * mysql/mariadb client; without one the dump is replayed through PDO.
     */
    public static function restore(string $sql, ?string $connection = null): void
    {
        $conn = DB::connection($connection);
        $driver = $conn->getDriverName();

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            $binary = self::findRestoreBinary();
            if ($binary !== null) {
                self::restoreViaBinary($binary, $sql, $connection);

                return;
            }

            Log::warning('backup: no mysql/mariadb client on this machine — restoring through the pure-PHP PDO path');
        }

        self::restoreViaPdo($sql, $connection);
    }

    /**
     * First runnable restore client among MYSQL_PATH, mysql and mariadb.
     */
    public static function findRestoreBinary(): ?string
    {
        $candidates = array_values(array_filter([
            env('MYSQL_PATH') ?: null,
            'mysql',
            'mariadb',
        ]));

        foreach ($candidates as $candidate) {
            try {
                $probe = Process::timeout(10)->run([$candidate, '--version']);
            } catch (\Throwable) {
                continue;
            }

            if ($probe->successful()) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * Restore by piping the dump into the client — the mysqldump-compatible
     * path, unchanged in spirit from the original implementation.
     */
    private static function restoreViaBinary(string $binary, string $sql, ?string $connection = null): void
    {
        $conn = DB::connection($connection);

        // SECURITY: credentials through --defaults-extra-file, never argv.
        $defaultsFile = tempnam(sys_get_temp_dir(), 'hims_db_');
        File::put($defaultsFile, '[mysql]'
            ."\nuser=".(string) ($conn->getConfig('username') ?? '')
            ."\npassword=".(string) ($conn->getConfig('password') ?? '')."\n");
        @chmod($defaultsFile, 0600);

        $result = Process::env(self::childEnv())->timeout(3600)->input($sql)->run([
            $binary,
            "--defaults-extra-file={$defaultsFile}",
            '--host='.(string) ($conn->getConfig('host') ?? '127.0.0.1'),
            '--port='.(int) ($conn->getConfig('port') ?? 3306),
            (string) $conn->getDatabaseName(),
        ]);
        File::delete($defaultsFile);

        if (! $result->successful()) {
            $detail = trim($result->errorOutput().' '.$result->output());
            Log::error('backup:mysql restore failed', ['exit' => $result->exitCode(), 'detail' => mb_substr($detail, -2000)]);
            throw new RuntimeException('MySQL restore failed (exit '.$result->exitCode().'): '.mb_substr($detail !== '' ? $detail : 'no output — check DB credentials and that the database exists', 0, 500));
        }
    }

    /**
     * Restore by executing each statement through PDO. Works for both our
     * pure-PHP dumps and mysqldump output without routines/DELIMITER blocks.
     * Public so tests can force the no-binary path on a live MySQL connection.
     */
    public static function restoreViaPdo(string $sql, ?string $connection = null): void
    {
        $statements = self::splitStatements($sql);
        if ($statements === []) {
            throw new RuntimeException('The SQL dump contains no executable statements.');
        }

        $pdo = DB::connection($connection)->getPdo();

        foreach ($statements as $statement) {
            // DELIMITER is a client directive, not a server statement. Dumps with
            // routines/triggers (mysqldump emits them) would be split wrongly at
            // the semicolons inside BEGIN...END bodies — refuse them explicitly
            // rather than leaving the database half-restored.
            if (str_starts_with(strtolower($statement), 'delimiter')) {
                throw new RuntimeException(
                    'This dump contains stored routines/triggers (DELIMITER blocks), which the pure-PHP restore path cannot replay. Set MYSQL_PATH to restore it with the mysql client, or make the backup again on a machine without client binaries.'
                );
            }

            $pdo->exec($statement);
        }
    }

    /**
     * Split a dump into single statements. Tracks ' and " strings (with
     * backslash escapes and doubled quotes), ` identifiers, -- line comments
     * and /* block comments — while letting /*! ... * / version directives
     * (mysqldump emits them) through as executable code.
     */
    private static function splitStatements(string $sql): array
    {
        $statements = [];
        $buffer = '';
        $length = strlen($sql);
        $state = 'code'; // code | single | double | backtick | line | block
        $directive = false;
        $i = 0;

        while ($i < $length) {
            $char = $sql[$i];
            $next = $sql[$i + 1] ?? '';

            switch ($state) {
                case 'single':
                case 'double':
                    $buffer .= $char;
                    if ($char === '\\') {
                        $buffer .= $next;
                        $i += 2;
                        break;
                    }
                    if ($char === ($state === 'single' ? "'" : '"')) {
                        if ($next === $char) {
                            $buffer .= $next;
                            $i += 2;
                            break;
                        }
                        $state = 'code';
                    }
                    $i++;
                    break;

                case 'backtick':
                    $buffer .= $char;
                    if ($char === '`') {
                        if ($next === '`') {
                            $buffer .= $next;
                            $i += 2;
                            break;
                        }
                        $state = 'code';
                    }
                    $i++;
                    break;

                case 'line':
                    if ($char === "\n") {
                        $state = 'code';
                        $buffer .= $char;
                    }
                    $i++;
                    break;

                case 'block':
                    if ($char === '*' && $next === '/') {
                        $buffer .= '*/';
                        $state = 'code';
                        $i += 2;
                        break;
                    }
                    if ($directive) {
                        $buffer .= $char;
                    }
                    $i++;
                    break;

                default: // code
                    if ($char === "'" || $char === '"') {
                        $state = $char === "'" ? 'single' : 'double';
                        $buffer .= $char;
                        $i++;
                        break;
                    }
                    if ($char === '`') {
                        $state = 'backtick';
                        $buffer .= $char;
                        $i++;
                        break;
                    }
                    if ($char === '-' && $next === '-' && in_array($sql[$i + 2] ?? ' ', [' ', "\n", "\r", "\t", ''], true)) {
                        $state = 'line';
                        $i += 2;
                        break;
                    }
                    if ($char === '#') {
                        $state = 'line';
                        $i++;
                        break;
                    }
                    if ($char === '/' && $next === '*') {
                        $directive = ($sql[$i + 2] ?? '') === '!';
                        if ($directive) {
                            $buffer .= '/*';
                        }
                        $state = 'block';
                        $i += 2;
                        break;
                    }
                    if ($char === ';') {
                        $statement = trim($buffer);
                        if ($statement !== '') {
                            $statements[] = $statement;
                        }
                        $buffer = '';
                        $i++;
                        break;
                    }
                    $buffer .= $char;
                    $i++;
                    break;
            }
        }

        $statement = trim($buffer);
        if ($statement !== '') {
            $statements[] = $statement;
        }

        return $statements;
    }

    /**
     * Environment for spawned MySQL client processes (Winsock-capable even
     * under stripped web SAPIs / schedulers). Mirrors the original
     * AdminController::mysqlChildEnv().
     */
    private static function childEnv(): array
    {
        $env = array_merge(getenv() ?: [], $_ENV ?? []);
        $env['SystemRoot'] = $env['SystemRoot'] ?? ($_SERVER['SystemRoot'] ?? 'C:\\Windows');
        $env['SYSTEMDRIVE'] = $env['SYSTEMDRIVE'] ?? 'C:';
        $env['TEMP'] = $env['TEMP'] ?? sys_get_temp_dir();
        $env['TMP'] = $env['TMP'] ?? sys_get_temp_dir();
        if (empty($env['Path']) && ! empty($env['PATH'])) {
            $env['Path'] = $env['PATH'];
        }

        return $env;
    }
}
