<?php

use Illuminate\Support\Facades\Route;
use Laxmidhar\LogLens\Http\Controllers\ApiController;
use Laxmidhar\LogLens\Http\Controllers\AssetController;
use Laxmidhar\LogLens\Http\Controllers\LogLensController;
use Laxmidhar\LogLens\Http\Middleware\Authorize;

$prefix = trim((string) config('loglens.route_prefix', 'logs'), '/');

// Styles, scripts and images, served from the package so nothing has to be published.
Route::get($prefix . '/_assets/{file}', AssetController::class)
    ->where('file', '[A-Za-z0-9._-]+')
    ->name('loglens.asset');

Route::prefix($prefix)
    ->middleware(array_merge((array) config('loglens.middleware', ['web']), [Authorize::class]))
    ->name('loglens.')
    ->group(function () {
        Route::get('/', [LogLensController::class, 'index'])->name('index');
        Route::get('/entry', [LogLensController::class, 'entry'])->name('entry');
        Route::get('/tail', [LogLensController::class, 'tail'])->name('tail');
        Route::post('/clear/{file?}', [LogLensController::class, 'clear'])->name('clear');
        Route::post('/delete/{file?}', [LogLensController::class, 'delete'])->name('delete');
        Route::get('/download/{file?}', [LogLensController::class, 'download'])->name('download');
        Route::post('/upload', [LogLensController::class, 'upload'])->name('upload');
    });

if (config('loglens.api', true)) {
    $apiMiddleware = config('loglens.api_middleware') ?? config('loglens.middleware', ['web']);

    Route::prefix($prefix . '/api')
        ->middleware(array_merge((array) $apiMiddleware, [Authorize::class]))
        ->name('loglens.api.')
        ->group(function () {
            Route::get('/files', [ApiController::class, 'files'])->name('files');
            Route::get('/entries', [ApiController::class, 'entries'])->name('entries');
            Route::get('/entries/{offset}', [ApiController::class, 'entry'])->where('offset', '[0-9]+')->name('entry');
            Route::get('/groups', [ApiController::class, 'groups'])->name('groups');
            Route::get('/stats', [ApiController::class, 'stats'])->name('stats');
        });
}
