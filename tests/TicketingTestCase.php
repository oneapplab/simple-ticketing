<?php

namespace Tests;

use Orchestra\Testbench\TestCase;
use Yeknava\SimpleTicketing\SimpleTicketingServiceProvider;

abstract class TicketingTestCase extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->loadMigrationsFrom(__DIR__ . '/../migrations');
        $this->loadMigrationsFrom(__DIR__ . '/migrations');
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing.foreign_key_constraints', true);
        $app['config']->set('app.key', 'base64:' . base64_encode(random_bytes(32)));
        $app['config']->set('simple-ticketing.admin_email', null);
        $app['config']->set('auth.providers.users.model', UserModel::class);
    }

    protected function getPackageProviders($app): array
    {
        return [SimpleTicketingServiceProvider::class];
    }
}
