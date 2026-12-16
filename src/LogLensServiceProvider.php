<?php

namespace Laxmidhar\LogLens;

use Illuminate\Support\ServiceProvider;
use Laxmidhar\LogLens\Services\LogParser;

class LogLensServiceProvider extends ServiceProvider
{
    public function register()
    {
        $this->mergeConfigFrom(
            __DIR__ . '/config/loglens.php',
            'loglens'
        );

        $this->app->singleton(LogParser::class, static fn () => new LogParser());
    }

    public function boot()
    {
        $this->loadViewsFrom(
            __DIR__ . '/../resources/views',
            'loglens'
        );

        if (config('loglens.enabled', true)) {
            $this->loadRoutesFrom(__DIR__ . '/../routes/web.php');
        }

        if ($this->app->runningInConsole()) {
            // Since 1.1 assets are served by the package itself. Publishing them is optional.
            $this->publishes([
                __DIR__ . '/../public' => public_path('vendor/loglens'),
            ], 'loglens-assets');

            $this->publishes([
                __DIR__ . '/config/loglens.php' => config_path('loglens.php'),
            ], 'loglens-config');

            $this->publishes([
                __DIR__ . '/../resources/views' => resource_path('views/vendor/loglens'),
            ], 'loglens-views');
        }
    }
}
