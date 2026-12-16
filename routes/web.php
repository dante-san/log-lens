<?php

use Illuminate\Support\Facades\Route;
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
        Route::post('/delete/{file}', [LogLensController::class, 'delete'])->name('delete');
        Route::get('/download/{file?}', [LogLensController::class, 'download'])->name('download');
        Route::post('/upload', [LogLensController::class, 'upload'])->name('upload');
    });
