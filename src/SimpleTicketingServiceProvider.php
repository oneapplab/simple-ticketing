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
            __DIR__.'/config/simple-ticketing.php',
        ], 'config');

        $this->loadRoutesFrom(__DIR__.'/routes.php');

    }
}
