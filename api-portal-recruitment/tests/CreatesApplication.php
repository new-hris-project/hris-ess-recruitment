<?php

namespace Tests;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;

trait CreatesApplication
{
    /**
     * Creates the application.
     */
    public function createApplication(): Application
    {
        $app = require __DIR__.'/../bootstrap/app.php';

        // Tests never use the .env database: in-memory SQLite only. Runs right after the config is loaded and
        // before the providers boot (AppServiceProvider already touches the default connection).
        // The models resolve table names as "<DB_PREFIX><database>.<table>"; phpunit.xml sets that schema to
        // "main", which is SQLite's own.
        $app->afterBootstrapping(LoadConfiguration::class, function (Application $app) {
            $app['config']->set('database.connections.testing', [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => '',
                'foreign_key_constraints' => true,
            ]);
            $app['config']->set('database.default', 'testing');
        });

        $app->make(Kernel::class)->bootstrap();

        if ($app['db']->connection()->getDriverName() !== 'sqlite') {
            throw new \RuntimeException('Tests must run on SQLite, refusing to continue.');
        }

        return $app;
    }
}
