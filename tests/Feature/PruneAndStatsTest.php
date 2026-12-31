<?php

use Illuminate\Support\Facades\File;

beforeEach(function () {
    $this->writeLog('laravel.log', $this->sampleLog());
    $this->old = $this->writeLog('old.log', "[2026-01-01 00:00:00] local.INFO: x\n");
    touch($this->old, now()->subDays(40)->getTimestamp());
});

it('deletes only files that have not changed for the given days', function () {
    File::ensureDirectoryExists(storage_path('logs/daily'));
    $nested = $this->writeLog('daily/older.log', "x\n");
    touch($nested, now()->subDays(31)->getTimestamp());
    $other = $this->writeLog('old.json', '{}');
    touch($other, now()->subDays(90)->getTimestamp());

    $this->artisan('loglens:prune', ['--force' => true])->assertSuccessful();

    expect(File::exists($this->old))->toBeFalse()
        ->and(File::exists($nested))->toBeFalse()
        ->and(File::exists($other))->toBeTrue()
        ->and(File::exists(storage_path('logs/laravel.log')))->toBeTrue();
});

it('asks first, and deletes nothing on no or with --dry-run', function () {
    $this->artisan('loglens:prune')
        ->expectsConfirmation("Delete this file? This can't be undone.", 'no')
        ->assertSuccessful();
    $this->artisan('loglens:prune', ['--dry-run' => true])
        ->expectsOutputToContain('old.log')
        ->assertSuccessful();
    $this->artisan('loglens:prune', ['--days' => 60, '--force' => true])->assertSuccessful();

    expect(File::exists($this->old))->toBeTrue();
});

it('refuses days that are not a whole number of 1 or more', function (string $days) {
    $this->artisan('loglens:prune', ['--days' => $days, '--force' => true])->assertFailed();

    expect(File::exists($this->old))->toBeTrue();
})->with(['0', '-5', '1.5', 'week', '']);

it('leaves other folders alone unless asked', function () {
    $server = $this->logsPath . '/server';
    File::ensureDirectoryExists($server);
    File::put($server . '/access.log', "x\n");
    touch($server . '/access.log', now()->subDays(90)->getTimestamp());
    config(['loglens.paths' => ['App' => storage_path('logs'), 'Nginx' => $server]]);

    $this->artisan('loglens:prune', ['--force' => true])->assertSuccessful();
    expect(File::exists($server . '/access.log'))->toBeTrue()
        ->and(File::exists($this->old))->toBeFalse();

    $this->artisan('loglens:prune', ['--force' => true, '--all-folders' => true])->assertSuccessful();
    expect(File::exists($server . '/access.log'))->toBeFalse();
});

it('finds old files past the number of files the page lists', function () {
    config(['loglens.max_files' => 1]);

    $this->artisan('loglens:prune', ['--force' => true])->assertSuccessful();

    expect(File::exists($this->old))->toBeFalse()
        ->and(config('loglens.max_files'))->toBe(1);
});

it('prints how many entries of each level a file has', function () {
    // No file given: the newest one.
    \Illuminate\Support\Facades\Artisan::call('loglens:stats');
    $output = \Illuminate\Support\Facades\Artisan::output();

    expect($output)->toContain('laravel.log')
        ->toMatch('/Critical[ .]+1\b/')
        ->toMatch('/Emergency[ .]+0\b/')
        ->toMatch('/All[ .]+5\b/');

    $this->artisan('loglens:stats', ['file' => 'old.log'])->assertSuccessful();
    $this->artisan('loglens:stats', ['file' => '../.env'])->expectsOutputToContain('old.log')->assertFailed();
});
