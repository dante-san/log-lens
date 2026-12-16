<?php

use Illuminate\Support\Facades\File;
use Laxmidhar\LogLens\Services\LogFiles;

function putLog(string $path, string $contents = "[2026-03-01 10:00:00] local.ERROR: Something broke\n"): string
{
    File::ensureDirectoryExists(dirname($path));
    File::put($path, $contents);

    return $path;
}

beforeEach(function () {
    $this->writeLog('laravel.log', $this->sampleLog());
    putLog(storage_path('logs/daily/laravel-2026-03-01.log'), "[2026-03-01 10:00:00] local.ERROR: From the daily folder\n");
    putLog(storage_path('logs/daily/old/laravel-2026-01-01.log'));
    putLog(storage_path('logs/.hidden/secret.log'));
    putLog(storage_path('logs/rotated.log.1'));
    putLog(storage_path('logs/image.png'));
});

it('lists files in subfolders, but not hidden folders or other file types', function () {
    $ids = array_column(app(LogFiles::class)->all(), 'id');
    sort($ids);

    expect($ids)->toBe(['daily/laravel-2026-03-01.log', 'daily/old/laravel-2026-01-01.log', 'laravel.log', 'rotated.log.1']);
});

it('respects the subfolder settings', function () {
    config(['loglens.subfolder_depth' => 1]);
    expect(array_column(app(LogFiles::class)->all(), 'id'))->not->toContain('daily/old/laravel-2026-01-01.log')
        ->toContain('daily/laravel-2026-03-01.log');

    config(['loglens.subfolders' => false]);
    expect(array_column(app(LogFiles::class)->all(), 'id'))->not->toContain('daily/laravel-2026-03-01.log');
});

it('shows a file from a subfolder, grouped by folder in the picker', function () {
    $this->get('/logs?file=daily/laravel-2026-03-01.log')
        ->assertOk()
        ->assertSee('From the daily folder')
        ->assertSee('<optgroup label="daily">', false)
        ->assertSee('value="daily/laravel-2026-03-01.log" selected', false)
        ->assertSee('download?file=daily%2Flaravel-2026-03-01.log', false);
});

it('still finds a subfolder file by its name alone, as links from 1.0 do', function () {
    $this->get('/logs?file=laravel-2026-03-01.log')->assertOk()->assertSee('From the daily folder');
});

it('downloads, empties and deletes files in subfolders', function () {
    $this->get('/logs/download?file=daily/laravel-2026-03-01.log')->assertOk()->assertDownload('laravel-2026-03-01.log');

    $this->post('/logs/clear?file=daily/laravel-2026-03-01.log')->assertRedirect()->assertSessionHas('success');
    expect(File::get(storage_path('logs/daily/laravel-2026-03-01.log')))->toBe('');

    $this->post('/logs/delete?file=daily/old/laravel-2026-01-01.log')->assertSessionHas('success');
    expect(File::exists(storage_path('logs/daily/old/laravel-2026-01-01.log')))->toBeFalse();
});

it('refuses files outside the list', function () {
    putLog(storage_path('secret.log'));

    foreach (['../secret.log', 'daily/../../secret.log', '.hidden/secret.log', 'image.png', '/etc/passwd'] as $id) {
        $this->get('/logs/download?file=' . urlencode($id))->assertRedirect()->assertSessionHas('error');
        $this->post('/logs/clear?file=' . urlencode($id))->assertSessionHas('error');
    }

    expect(File::get(storage_path('secret.log')))->not->toBe('');
});

it('reads more than one folder, each with its own label', function () {
    $nginx = sys_get_temp_dir() . '/loglens-nginx-' . getmypid() . '-' . bin2hex(random_bytes(3));
    putLog($nginx . '/access.log', '203.0.113.9 - - [01/Mar/2026:10:00:00 +0000] "GET /health HTTP/1.1" 503 0 "-" "-"' . "\n");

    try {
        config(['loglens.paths' => ['App' => storage_path('logs'), 'Web server' => $nginx]]);

        $files = app(LogFiles::class);
        expect($files->find('web-server:access.log'))->not->toBeNull()
            ->and($files->uploadPath())->toBe(str_replace('\\', '/', storage_path('logs')));

        $this->get('/logs?file=web-server:access.log')
            ->assertOk()
            ->assertSee('GET /health 503')
            ->assertSee('Access log')
            ->assertSee('<optgroup label="Web server">', false)
            ->assertSee('<optgroup label="App">', false);

        $this->get('/logs/download/web-server:access.log')->assertOk();
    } finally {
        File::deleteDirectory($nginx);
    }
});
