<?php

namespace Yeknava\SimpleTicketing;

use Illuminate\Support\ServiceProvider;

class SimpleTicketingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/simple-ticketing.php', 'simple-ticketing');
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__ . '/../resources/views', 'simple-ticketing');
        $this->loadTranslationsFrom(__DIR__ . '/../lang', 'simple-ticketing');

        $this->publishes([
            __DIR__ . '/../config/simple-ticketing.php' => $this->app->configPath('simple-ticketing.php'),
        ], 'simple-ticketing-config');

        $this->publishesMigrations([
            __DIR__ . '/../migrations' => database_path('migrations'),
        ], 'simple-ticketing-migrations');

        if (config('simple-ticketing.use_routes')) {
            $this->loadRoutesFrom(__DIR__ . '/routes.php');
        }
    }
}
