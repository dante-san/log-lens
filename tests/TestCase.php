<?php

namespace Laxmidhar\LogLens\Tests;

use Illuminate\Support\Facades\File;
use Laxmidhar\LogLens\LogLens;
use Laxmidhar\LogLens\LogLensServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    protected string $logsPath;

    protected function setUp(): void
    {
        parent::setUp();

        // Each test (and each parallel worker) gets its own logs folder.
        $this->logsPath = sys_get_temp_dir() . '/loglens-tests-' . getmypid() . '-' . bin2hex(random_bytes(4));
        File::ensureDirectoryExists($this->logsPath);
        $this->app->useStoragePath($this->logsPath . '/storage');
        File::ensureDirectoryExists(storage_path('logs'));
    }

    protected function tearDown(): void
    {
        LogLens::auth(null);
        File::deleteDirectory($this->logsPath);

        parent::tearDown();
    }

    protected function defineEnvironment($app)
    {
        // One compiled-view folder per worker, so parallel runs on Windows don't fight over the same files.
        $compiled = sys_get_temp_dir() . '/loglens-views-' . getmypid();
        File::ensureDirectoryExists($compiled);
        $app['config']->set('view.compiled', $compiled);
    }

    protected function getPackageProviders($app)
    {
        return [LogLensServiceProvider::class];
    }

    protected function writeLog(string $name, string $contents): string
    {
        $path = storage_path('logs/' . $name);
        File::put($path, $contents);

        return $path;
    }

    protected function sampleLog(): string
    {
        return implode("\n", [
            '[2026-02-20 09:00:00] local.INFO: App started',
            '[2026-02-21 10:15:30] local.WARNING: Disk almost full {"free_mb":120}',
            '[2026-02-22 11:07:15] local.ERROR: Cannot redeclare custom_email_validation() {"exception":"[object] (Symfony\\\\Component\\\\ErrorHandler\\\\Error\\\\FatalError(code: 0): Cannot redeclare custom_email_validation() at D:\\\\app\\\\helpers.php:13)',
            '[stacktrace]',
            '#0 {main}',
            '"} ',
            '[2026-02-23 12:00:00] production.DEBUG: Query ran',
            '    select * from users',
            '[2026-02-23T13:30:45.123456+00:00] production.CRITICAL: Payment service down',
            '',
        ]);
    }
}
