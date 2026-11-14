<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * The application must never carry a database inside the image.
 *
 * HostForge's build warns about it directly: database/database.sqlite is part
 * of the image, so every deployment replaces it and anything written since the
 * last one is lost, and the managed MariaDB that already has credentials in the
 * environment goes unused because a database file in the repository usually
 * means the app is reading that file instead.
 *
 * All three were true here. config/database.php defaulted DB_CONNECTION to
 * sqlite and its path to database_path('database.sqlite'), and that file was
 * tracked in git — so a clone with no .env, which is exactly what a container
 * is, silently used a throwaway copy of a seeded demo database. 401 rows across
 * 36 tables, of which the 15 patients would have looked like real records.
 */
class NoBundledDatabaseTest extends TestCase
{
    public function test_the_sqlite_database_is_not_tracked_by_git(): void
    {
        $tracked = [];
        // No `2>/dev/null`: that redirect is Unix syntax and fails on Windows.
        exec('git ls-files database/', $tracked, $status);

        $this->assertSame(0, $status, 'Could not read the git index.');

        $databases = array_values(array_filter($tracked, function (string $path) {
            return str_ends_with(strtolower($path), '.sqlite')
                || preg_match('/\.sqlite-(journal|shm|wal)$/i', $path);
        }));

        $this->assertSame(
            [],
            $databases,
            "A database file is tracked and would ship inside the image:\n".implode("\n", $databases)
        );
    }

    public function test_sqlite_databases_are_gitignored(): void
    {
        $ignore = file_get_contents(base_path('.gitignore'));

        $this->assertMatchesRegularExpression('/database\/\*\.sqlite/', $ignore);
    }

    /**
     * The default path is what actually caused the silent switch. A file inside
     * the application directory is inside the image, so production must not name
     * one — unless the platform mounted a volume and said where.
     *
     * Asserted against the config source rather than the resolved value: the
     * branch depends on env vars that only exist inside a container, and forcing
     * them here would test the test rather than the config.
     */
    public function test_production_never_defaults_to_a_database_inside_the_app_directory(): void
    {
        $contents = file_get_contents(config_path('database.php'));

        // Comments are stripped first: this file documents the very mistake it
        // is being checked for, so a naive substring search trips over its own
        // explanation.
        $code = preg_replace('#//[^\r\n]*#', '', $contents);

        $this->assertStringContainsString(
            "env('APP_ENV') === 'production'",
            $code,
            'The sqlite path must branch on APP_ENV.'
        );

        $this->assertStringContainsString(
            "env('DATA_DIR')",
            $code,
            'Production should use the mounted volume HostForge provides.'
        );

        // app() inside a config file runs before the 'env' binding exists.
        $this->assertStringNotContainsString(
            'app()->isProduction()',
            $code,
            'Config files must not call app(); use env() directly.'
        );
    }

    /**
     * Both spellings must work. DB_URL is Laravel's own; DATABASE_URL is the
     * near-universal PaaS convention, and HostForge reports credentials as
     * already present in the environment without naming the variables. If it uses
     * the DATABASE_URL form and the app ignores it, the result is the same silent
     * fall back to sqlite.
     */
    public function test_both_url_spellings_are_accepted(): void
    {
        $contents = file_get_contents(config_path('database.php'));

        foreach (['mysql', 'mariadb', 'pgsql', 'sqlsrv', 'sqlite'] as $connection) {
            $this->assertStringContainsString(
                "'url' => env('DB_URL', env('DATABASE_URL'))",
                $contents,
                "The {$connection} connection ignores DATABASE_URL."
            );
        }
    }
}
