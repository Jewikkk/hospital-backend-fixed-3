<?php

namespace Tests\Feature;

use App\Bootstrap\ProductionPosture;
use RuntimeException;
use Tests\TestCase;

/**
 * The production posture guards, and the one context where they must stand down.
 *
 * These shipped with no coverage, so a build-time false positive made it all the
 * way to a production deploy: the Docker image build ran
 * `composer dump-autoload`, which fires composer's post-autoload-dump hook,
 * which runs `artisan package:discover`, which boots the framework with no .env
 * in the context. Config fell back to APP_ENV=production and DB_USERNAME=root,
 * the guard correctly read that as "production on the root user", and the build
 * died at step 16 of 16.
 *
 * The guard was right about the config and wrong about the moment. Nothing was
 * misconfigured at build time; nothing had been configured yet.
 */
class ProductionPostureTest extends TestCase
{
    // No RefreshDatabase: enforce() only reads config. Pointing
    // database.default at mysql is the point of half these tests, and
    // RefreshDatabase would then try to open a real MySQL connection that does
    // not exist on a test machine.

    private array $originalArgv;

    protected function setUp(): void
    {
        parent::setUp();

        $this->originalArgv = $_SERVER['argv'] ?? [];

        // The untouched defaults, i.e. exactly what a build with no .env sees.
        $this->app['env'] = 'production';
        config([
            'database.default' => 'mysql',
            'database.connections.mysql.username' => 'root',
            'session.secure' => false,
        ]);
    }

    protected function tearDown(): void
    {
        $_SERVER['argv'] = $this->originalArgv;

        parent::tearDown();
    }

    /**
     * The regression itself: this exact argv is what composer invokes, with the
     * config defaults an image build sees. It must not throw.
     */
    public function test_the_build_that_failed_does_not_throw(): void
    {
        $_SERVER['argv'] = ['artisan', 'package:discover', '--ansi'];

        (new ProductionPosture())->enforce();

        // Asserted by reaching this line.
        $this->assertTrue(true);
    }

    /**
     * Every artifact command is exempt, not just the one that broke. A platform
     * adding `php artisan optimize` to its Dockerfile should not rediscover this
     * the hard way.
     */
    public function test_every_artifact_command_is_exempt(): void
    {
        $commands = [
            'package:discover',
            'package:discover-cache',
            'config:cache',
            'config:clear',
            'route:cache',
            'route:clear',
            'view:cache',
            'view:clear',
            'event:cache',
            'event:clear',
            'optimize',
            'optimize:clear',
        ];

        foreach ($commands as $command) {
            $_SERVER['argv'] = ['artisan', $command];

            try {
                (new ProductionPosture())->enforce();
                $this->addToAssertionCount(1);
            } catch (RuntimeException $e) {
                $this->fail("`{$command}` must be exempt from the posture guards, but it threw: {$e->getMessage()}");
            }
        }
    }

    /**
     * ...and the exemption must not extend past artifact building. A migration
     * runs against a real database, so it is exactly where the posture matters.
     */
    public function test_a_command_that_reaches_the_database_is_still_checked(): void
    {
        $_SERVER['argv'] = ['artisan', 'migrate', '--force'];

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('must not use the database superuser');

        (new ProductionPosture())->enforce();
    }

    /**
     * The guard has to judge the connection the app will actually open.
     *
     * Reading a hardcoded `database.connections.mysql.username` was wrong in both
     * directions: with no .env in the image this app falls back to SQLite, so the
     * MySQL key described a connection nothing used, and a Postgres deployment
     * would have been judged by MySQL credentials too.
     */
    public function test_it_judges_the_active_connection_not_mysql(): void
    {
        config([
            'database.default' => 'sqlite',
            'database.connections.mysql.username' => 'root',
            'database.connections.sqlite.username' => null,
            'session.secure' => true,
        ]);
        $_SERVER['argv'] = ['artisan', 'migrate'];

        // The mysql credentials say root, but nothing is connecting to mysql.
        (new ProductionPosture())->enforce();

        $this->assertTrue(true);
    }

    public function test_production_on_the_root_user_is_refused(): void
    {
        config(['database.default' => 'mysql']);
        $_SERVER['argv'] = ['artisan', 'migrate'];

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('must not use the database superuser');

        (new ProductionPosture())->enforce();
    }

    /**
     * The guard behind the guard: the build log stopped at the root-user message,
     * but SESSION_SECURE_COOKIE was one line below it and unset by default. It
     * would have been the very next failure once the first was cleared.
     */
    public function test_production_without_secure_cookies_is_refused(): void
    {
        config([
            'database.connections.mysql.username' => 'hims_app',
            'session.secure' => false,
        ]);
        $_SERVER['argv'] = ['artisan', 'migrate'];

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('SESSION_SECURE_COOKIE must be true in production');

        (new ProductionPosture())->enforce();
    }

    public function test_a_correctly_configured_production_passes(): void
    {
        config([
            'database.connections.mysql.username' => 'hims_app',
            'session.secure' => true,
        ]);
        $_SERVER['argv'] = ['artisan', 'migrate'];

        (new ProductionPosture())->enforce();

        $this->assertTrue(true);
    }

    /**
     * Outside production the guards never applied, and removing the exemption
     * must not have changed that.
     */
    public function test_non_production_is_never_gated(): void
    {
        $this->app['env'] = 'local';
        $_SERVER['argv'] = ['artisan', 'migrate'];

        (new ProductionPosture())->enforce();

        $this->assertTrue(true);
    }
}