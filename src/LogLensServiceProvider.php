<?php

namespace Laxmidhar\LogLens;

use Illuminate\Support\ServiceProvider;
use Laxmidhar\LogLens\Console\ClearCommand;
use Laxmidhar\LogLens\Console\InstallCommand;
use Laxmidhar\LogLens\Console\PruneCommand;
use Laxmidhar\LogLens\Console\StatsCommand;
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

        $this->loadTranslationsFrom(__DIR__ . '/../lang', 'loglens');

        if (config('loglens.enabled', true)) {
            $this->loadRoutesFrom(__DIR__ . '/../routes/web.php');
        }

        if ($this->app->runningInConsole()) {
            $this->commands([
                InstallCommand::class,
                ClearCommand::class,
                PruneCommand::class,
                StatsCommand::class,
            ]);

            // Since 1.3 assets are served by the package itself. Publishing them is optional.
            $this->publishes([
                __DIR__ . '/../public' => public_path('vendor/loglens'),
            ], 'loglens-assets');

            $this->publishes([
                __DIR__ . '/config/loglens.php' => config_path('loglens.php'),
            ], 'loglens-config');

            $this->publishes([
                __DIR__ . '/../resources/views' => resource_path('views/vendor/loglens'),
            ], 'loglens-views');

            $this->publishes([
                __DIR__ . '/../lang' => $this->app->langPath('vendor/loglens'),
            ], 'loglens-lang');
        }
    }
}
