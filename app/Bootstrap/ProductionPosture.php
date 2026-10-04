<?php

namespace App\Bootstrap;

use RuntimeException;

/**
 * Refuses to boot production on a posture that would be unsafe.
 *
 * These assertions are about the environment the container will SERVE in, not
 * the environment that compiled it. That distinction is the whole point.
 *
 * An image is built before the runtime secrets exist. Laravel's config defaults
 * are deliberately optimistic — APP_ENV falls back to 'production',
 * DB_USERNAME falls back to 'root', SESSION_SECURE_COOKIE falls back to unset —
 * so inside a Docker build with no .env in the context, every assertion here
 * fires and fails the build for a configuration that may well be correct.
 * That is not a false positive in the usual sense: nothing is actually
 * misconfigured at that moment, because nothing has been configured yet.
 *
 * So the checks are skipped for the commands that only assemble artifacts:
 * composer's post-autoload-dump runs `artisan package:discover`, and platforms
 * commonly add config:cache / route:cache / view:cache. Those open no database
 * connection and serve no request, so there is no runtime posture to judge.
 *
 * Everything that can actually reach the database — every HTTP request, and
 * every other artisan command including migrate — is still checked. That is the
 * only place the answer means anything.
 */
class ProductionPosture
{
    /**
     * Commands that boot the framework purely to write build artifacts.
     *
     * An explicit allowlist rather than a heuristic, on purpose. A new build
     * command added to someone's Dockerfile fails loudly and gets added here;
     * a broad "am I in console?" or "is COMPOSER_BINARY set?" heuristic would
     * instead silently disable the guard in production if that variable ever
     * leaked into the runtime environment.
     */
    private const ARTIFACT_COMMANDS = [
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

    /**
     * @throws RuntimeException when production is reachable in an unsafe state.
     */
    public function enforce(): void
    {
        if (! app()->isProduction() || $this->isArtifactBuild()) {
            return;
        }

        if (config('database.connections.mysql.username') === 'root') {
            throw new RuntimeException(
                'Refusing to boot: production must not use the MySQL root user. Create hims_app per .env.example.'
            );
        }

        if (! config('session.secure')) {
            throw new RuntimeException(
                'Refusing to boot: SESSION_SECURE_COOKIE must be true in production (see docs/deploy/tls.md).'
            );
        }
    }

    private function isArtifactBuild(): bool
    {
        // An HTTP request is never a build, whatever argv happens to contain.
        if (! app()->runningInConsole()) {
            return false;
        }

        return array_intersect(self::ARTIFACT_COMMANDS, $_SERVER['argv'] ?? []) !== [];
    }
}