<?php

namespace Yeknava\SimpleTicketing;

use Illuminate\Support\ServiceProvider;

class SimpleTicketingServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     *
     * @return void
     */
    public function register()
    {
        //
    }

    /**
     * Bootstrap services.
     *
     * @return void
     */
    public function boot()
    {
        $this->publishes([
            __DIR__ . '/../config/simple-ticketing.php' => $this->app->configPath().'/simple-ticketing.php'
        ]);

        $this->loadMigrationsFrom(__DIR__.'/src/migrations/2019_09_11_153311_create_simple_tickets_table.php');

        $this->loadRoutesFrom(__DIR__.'/routes.php');

    }
}
