<?php

use Illuminate\Support\Facades\File;

beforeEach(function () {
    $this->writeLog('laravel.log', $this->sampleLog());
});

it('lists files', function () {
    $this->writeLog('access.log', '203.0.113.9 - - [01/Mar/2026:10:00:00 +0000] "GET / HTTP/1.1" 200 1 "-" "-"' . "\n");

    $files = collect($this->getJson('/logs/api/files')->assertOk()->json('data'))->keyBy('id');

    expect($files)->toHaveKeys(['laravel.log', 'access.log'])
        ->and($files['laravel.log'])->toMatchArray(['name' => 'laravel.log', 'folder' => '', 'format' => 'laravel'])
        ->and($files['access.log']['format'])->toBe('access')
        ->and($files['laravel.log']['size'])->toBe(strlen($this->sampleLog()));
});

it('returns entries with filters and pages', function () {
    $response = $this->getJson('/logs/api/entries?file=laravel.log&per_page=2&page=2')->assertOk();

    expect($response->json('meta'))->toMatchArray(['file' => 'laravel.log', 'format' => 'laravel', 'page' => 2, 'per_page' => 2, 'total' => 5, 'total_pages' => 3])
        ->and($response->json('data'))->toHaveCount(2)
        ->and($response->json('data.0'))->toHaveKeys(['timestamp', 'level', 'message', 'text', 'offset', 'exception', 'frames', 'extra'])
        ->and($response->json('data.0'))->not->toHaveKey('raw');

    $this->getJson('/logs/api/entries?file=laravel.log&level=error')
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.level', 'error')
        ->assertJsonPath('data.0.exception.class', 'Symfony\\Component\\ErrorHandler\\Error\\FatalError')
        ->assertJsonPath('data.0.exception.line', 13);

    $this->getJson('/logs/api/entries?search=payment')->assertJsonPath('meta.total', 1);
});

it('returns one entry by its offset', function () {
    $offset = $this->getJson('/logs/api/entries?level=critical')->json('data.0.offset');

    $this->getJson('/logs/api/entries/' . $offset . '?file=laravel.log')
        ->assertOk()
        ->assertJsonPath('data.message', 'Payment service down');

    $this->getJson('/logs/api/entries/3?file=laravel.log')->assertNotFound();
});

it('returns groups and stats', function () {
    File::append(storage_path('logs/laravel.log'), "[2026-02-24 08:00:00] local.CRITICAL: Payment service down\n");

    $this->getJson('/logs/api/groups')
        ->assertOk()
        ->assertJsonPath('data.0.count', 2)
        ->assertJsonPath('data.0.message', 'Payment service down')
        ->assertJsonPath('meta.group_count', 5);

    $this->getJson('/logs/api/stats?level=critical')
        ->assertOk()
        ->assertJsonPath('data.total', 6)
        ->assertJsonPath('data.matching', 2)
        ->assertJsonPath('data.levels.critical', 2);
});

it('answers 404 for files it does not list', function () {
    $this->getJson('/logs/api/entries?file=../.env')->assertNotFound();
    $this->getJson('/logs/api/groups?file=missing.log')->assertNotFound();
});

it('uses the same access checks as the page', function () {
    \Laxmidhar\LogLens\LogLens::auth(fn () => false);

    $this->getJson('/logs/api/files')->assertForbidden();
});
