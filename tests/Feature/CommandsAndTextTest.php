<?php

use Illuminate\Support\Facades\File;

beforeEach(function () {
    $this->writeLog('laravel.log', $this->sampleLog());
    $this->writeLog('worker.log', "[2026-03-01 10:00:00] local.INFO: Job done\n");
});

it('empties one file from the command line', function () {
    $this->artisan('loglens:clear', ['file' => 'worker.log', '--force' => true])->assertSuccessful();

    expect(File::get(storage_path('logs/worker.log')))->toBe('')
        ->and(File::get(storage_path('logs/laravel.log')))->not->toBe('');
});

it('asks before emptying, and leaves files alone on no', function () {
    $this->artisan('loglens:clear')
        ->expectsConfirmation('Empty laravel.log? This can\'t be undone.', 'no')
        ->assertSuccessful();

    expect(File::get(storage_path('logs/laravel.log')))->not->toBe('');
});

it('empties every file with --all', function () {
    $this->artisan('loglens:clear', ['--all' => true, '--force' => true])->assertSuccessful();

    expect(File::get(storage_path('logs/laravel.log')))->toBe('')
        ->and(File::get(storage_path('logs/worker.log')))->toBe('');
});

it('fails for a file it does not list', function () {
    $this->artisan('loglens:clear', ['file' => '../.env', '--force' => true])
        ->expectsOutputToContain('worker.log')
        ->assertFailed();
});

it('sets up the settings file and explains how to add a login', function () {
    // Publish into a folder of this test's own: the test app's config folder is shared by all
    // parallel workers, and a half-written file there breaks the others.
    $folder = sys_get_temp_dir() . '/loglens-config-' . getmypid() . '-' . bin2hex(random_bytes(3));
    File::ensureDirectoryExists($folder);
    $original = config_path('loglens.php');
    $this->app->useConfigPath($folder);

    // The copy target was worked out when the package started, so point it at the folder too.
    $retarget = function (string $to) {
        \Closure::bind(function () use ($to) {
            foreach ([&static::$publishes, &static::$publishGroups] as &$lists) {
                foreach ($lists as &$paths) {
                    foreach ($paths as $from => $dest) {
                        if (str_ends_with(str_replace('\\', '/', $from), 'src/config/loglens.php')) {
                            $paths[$from] = $to;
                        }
                    }
                }
            }
        }, null, \Illuminate\Support\ServiceProvider::class)();
    };
    $retarget($folder . '/loglens.php');

    try {
        $this->artisan('loglens:install')
            ->expectsOutputToContain('anyone who has the link')
            ->expectsOutputToContain('LogLens::auth')
            ->assertSuccessful();

        expect(File::exists($folder . '/loglens.php'))->toBeTrue();
    } finally {
        $retarget($original);
        File::deleteDirectory($folder);
    }
});

it('shows the page in another language', function () {
    app('translator')->addLines([
        'ui.search' => 'Suchen',
        'ui.all_entries' => 'Alle Einträge',
        'ui.levels.error' => 'Fehler',
        'ui.js.live_on' => 'Live ist an.',
        'ui.per_unit' => 'Einträge pro :unit',
        'ui.units.6 hours' => '6 Stunden',
        'ui.click_bar' => 'Klick auf einen Balken',
    ], 'de', 'loglens');
    app()->setLocale('de');

    $this->get('/logs')
        ->assertOk()
        ->assertSee('<html lang="de">', false)
        ->assertSee('Suchen')
        ->assertSee('Alle Einträge')
        ->assertSee('Fehler')
        ->assertSee('Live ist an.')
        ->assertSee('Einträge pro 6 Stunden')
        ->assertSee('Klick auf einen Balken')
        // Text that has no translation falls back to English.
        ->assertSee('Grouped');
});
