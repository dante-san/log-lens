<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Gate;
use Laxmidhar\LogLens\LogLens;

it('shows the newest entries and level counts', function () {
    $this->writeLog('laravel.log', $this->sampleLog());

    $this->get('/logs')
        ->assertOk()
        ->assertSee('laravel.log')
        ->assertSee('Payment service down')
        ->assertSee('Showing', false)
        ->assertSee('Critical')
        ->assertSee('_assets/loglens.css', false);
});

it('does not create files when storage/logs is empty', function () {
    $this->get('/logs')->assertOk()->assertSee('No log files yet');

    expect(File::files(storage_path('logs')))->toBeEmpty();
});

it('ignores file names that point outside the log folder', function () {
    $this->writeLog('laravel.log', $this->sampleLog());
    File::put(storage_path('secret.log'), '[2026-01-01 00:00:00] local.INFO: secret');

    $this->get('/logs?file=../secret.log')->assertOk()->assertDontSee('secret');
    $this->get('/logs/download/..%2Fsecret.log')->assertNotFound();
    $this->get('/logs/download/secret.log')->assertRedirect()->assertSessionHas('error');
    $this->post('/logs/clear/..%2Fsecret.log')->assertNotFound();
    expect(File::get(storage_path('secret.log')))->toContain('secret');
});

it('only empties files it lists', function () {
    $this->writeLog('laravel.log', $this->sampleLog());
    File::put(storage_path('logs/.gitignore'), "*\n");

    $this->post('/logs/clear/.gitignore')->assertRedirect()->assertSessionHas('error');
    expect(File::get(storage_path('logs/.gitignore')))->toBe("*\n");

    $this->post('/logs/clear/laravel.log')->assertRedirect()->assertSessionHas('success');
    expect(File::get(storage_path('logs/laravel.log')))->toBe('');
});

it('can turn off clearing and uploading', function () {
    $this->writeLog('laravel.log', $this->sampleLog());
    config(['loglens.allow_clear' => false, 'loglens.allow_upload' => false]);

    $this->get('/logs')->assertOk()->assertDontSee('Empty file')->assertDontSee('ll-upload-input', false);
    $this->post('/logs/clear/laravel.log')->assertForbidden();
    $this->post('/logs/upload', ['logFile' => UploadedFile::fake()->createWithContent('a.log', 'x')])->assertForbidden();
});

it('uploads .log files and refuses other types', function () {
    $this->postJson('/logs/upload', ['logFile' => UploadedFile::fake()->createWithContent('my app.log', $this->sampleLog())])
        ->assertOk()
        ->assertJson(['success' => true]);

    expect(File::glob(storage_path('logs/my_app-*.log')))->toHaveCount(1);

    $this->postJson('/logs/upload', ['logFile' => UploadedFile::fake()->createWithContent('shell.php', '<?php echo 1;')])
        ->assertStatus(422);
});

it('returns one entry as JSON for the detail panel', function () {
    $this->writeLog('laravel.log', $this->sampleLog());
    $offset = strpos($this->sampleLog(), '[2026-02-22');

    $this->getJson('/logs/entry?file=laravel.log&offset=' . $offset)
        ->assertOk()
        ->assertJsonPath('entry.level', 'ERROR')
        ->assertJsonPath('entry.exception.line', 13);

    $this->getJson('/logs/entry?file=laravel.log&offset=5')->assertNotFound();
    $this->getJson('/logs/entry?file=../x.log&offset=0')->assertNotFound();
});

it('opens an entry from a shared link', function () {
    $this->writeLog('laravel.log', $this->sampleLog());
    $offset = strpos($this->sampleLog(), '[2026-02-22');

    $this->get('/logs?file=laravel.log&entry=' . $offset)
        ->assertOk()
        ->assertSee('data-open-on-load', false)
        ->assertSee('FatalError');
});

it('checks the gate named in the config', function () {
    $this->writeLog('laravel.log', $this->sampleLog());
    config(['loglens.gate' => 'viewLogLens']);

    Gate::define('viewLogLens', fn ($user = null) => false);
    $this->get('/logs')->assertForbidden();

    Gate::define('viewLogLens', fn ($user = null) => true);
    $this->get('/logs')->assertOk();
});

it('uses the LogLens::auth callback', function () {
    LogLens::auth(fn ($request) => $request->query('key') === 'yes');

    $this->get('/logs')->assertForbidden();
    $this->get('/logs?key=yes')->assertOk();
});

it('warns when the page is open to everyone in production', function () {
    $this->app['env'] = 'production';

    $this->get('/logs')->assertOk()->assertSee('Anyone can open this page');

    config(['loglens.middleware' => ['web', 'auth']]);
    expect(LogLens::isProtected())->toBeTrue();

    config(['loglens.middleware' => ['web'], 'loglens.production_warning' => false]);
    $this->get('/logs')->assertOk()->assertDontSee('Anyone can open this page');
});

it('does not warn outside production', function () {
    $this->get('/logs')->assertOk()->assertDontSee('Anyone can open this page');
});

it('serves its own assets with long cache headers', function () {
    $response = $this->get('/logs/_assets/loglens.css');

    $response->assertOk();
    expect($response->headers->get('Content-Type'))->toContain('text/css')
        ->and($response->headers->get('Cache-Control'))->toContain('immutable');

    $this->get('/logs/_assets/style.css')->assertNotFound();
    $this->get('/logs/_assets/..%2F..%2Fcomposer.json')->assertNotFound();
});

it('keeps working with views published from 1.0', function (string $version) {
    $this->writeLog('laravel.log', $this->sampleLog());
    app('view')->prependNamespace('loglens', __DIR__ . '/../Fixtures/' . $version);

    $this->get('/logs')
        ->assertOk()
        ->assertSee('Laravel')
        ->assertSee('Payment service down');
})->with(['v1.0.3', 'develop-1.0']);

it('keeps old query strings working', function () {
    $this->writeLog('laravel.log', $this->sampleLog());

    $this->get('/logs?file=laravel.log&page=1&level=error&search=redeclare&date=2026-02-22')
        ->assertOk()
        ->assertSee('Showing', false)
        ->assertDontSee('Payment service down');
});
