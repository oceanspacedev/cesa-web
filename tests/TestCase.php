<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * Refuse to run when the suite would hit a real database, e.g. when a cached
     * production config overrides the sqlite settings from phpunit.xml.
     */
    protected function refreshApplication(): void
    {
        parent::refreshApplication();

        $connection = (string) $this->app['config']->get('database.default');
        $driver = $this->app['config']->get("database.connections.{$connection}.driver");

        if ($driver !== 'sqlite') {
            throw new RuntimeException(
                "Tests aborted: the default database connection [{$connection}] uses driver [{$driver}] instead of sqlite. "
                .'Clear the config cache (php artisan config:clear) or run with APP_CONFIG_CACHE pointing at a missing file.'
            );
        }
    }
}
