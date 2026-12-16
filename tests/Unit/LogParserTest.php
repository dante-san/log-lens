<?php

use Laxmidhar\LogLens\Services\LogParser;

beforeEach(function () {
    $this->parser = new LogParser();
    $this->path = $this->writeLog('laravel.log', $this->sampleLog());
});

it('returns entries newest first with the 1.0 keys', function () {
    $result = $this->parser->parse($this->path, [], 1, 50);

    expect($result['total'])->toBe(5)
        ->and($result['total_pages'])->toBe(1)
        ->and($result['current_page'])->toBe(1)
        ->and(array_column($result['entries'], 'level'))->toBe(['CRITICAL', 'DEBUG', 'ERROR', 'WARNING', 'INFO']);

    foreach ($result['entries'] as $entry) {
        expect($entry)->toHaveKeys(['timestamp', 'level', 'message', 'context', 'offset', 'env', 'text', 'trace']);
    }
});

it('reads ISO 8601 timestamps with fractions and time zones', function () {
    $entry = $this->parser->parse($this->path, [], 1, 50)['entries'][0];

    expect($entry['timestamp'])->toBe('2026-02-23T13:30:45.123456+00:00')
        ->and($entry['env'])->toBe('production')
        ->and($entry['message'])->toBe('Payment service down');
});

it('counts all eight levels and keeps the 1.0 stats keys', function () {
    $stats = $this->parser->stats($this->path);

    expect($stats)->toHaveKeys(['error', 'warning', 'info', 'debug', 'critical', 'notice', 'alert', 'emergency'])
        ->and($stats['error'])->toBe(1)
        ->and($stats['critical'])->toBe(1)
        ->and(array_sum($stats))->toBe(5);
});

it('keeps indentation in follow-on lines', function () {
    $debug = $this->parser->parse($this->path, ['level' => 'debug'], 1, 50)['entries'][0];

    expect($debug['context'])->toBe("    select * from users\n");
});

it('pulls out exception details and trailing JSON', function () {
    $entries = $this->parser->parse($this->path, [], 1, 50)['entries'];
    $error = $entries[2];
    $warning = $entries[3];

    expect($error['text'])->toBe('Cannot redeclare custom_email_validation()')
        ->and($error['exception'])->toMatchArray([
            'class' => 'Symfony\\Component\\ErrorHandler\\Error\\FatalError',
            'file' => 'D:\\app\\helpers.php',
            'line' => 13,
        ])
        ->and($error['trace'])->toContain('[stacktrace]')
        ->and($error['extra'])->toBeNull();

    expect($warning['text'])->toBe('Disk almost full')
        ->and($warning['extra'])->toBe(['free_mb' => 120]);
});

it('filters by level, date and case-insensitive search across the stack trace', function () {
    expect($this->parser->parse($this->path, ['level' => 'ERROR'], 1, 50)['total'])->toBe(1)
        ->and($this->parser->parse($this->path, ['date' => '2026-02-23'], 1, 50)['total'])->toBe(2)
        ->and($this->parser->parse($this->path, ['search' => 'SELECT * FROM'], 1, 50)['total'])->toBe(1)
        ->and($this->parser->parse($this->path, ['search' => 'stacktrace'], 1, 50)['total'])->toBe(1)
        ->and($this->parser->parse($this->path, ['search' => 'nothing like this'], 1, 50)['total'])->toBe(0);
});

it('splits into pages and clamps a page past the end', function () {
    $page2 = $this->parser->parse($this->path, [], 2, 2);
    $last = $this->parser->parse($this->path, [], 99, 2);

    expect($page2['total_pages'])->toBe(3)
        ->and(array_column($page2['entries'], 'level'))->toBe(['ERROR', 'WARNING'])
        ->and($last['current_page'])->toBe(3)
        ->and(array_column($last['entries'], 'level'))->toBe(['INFO']);
});

it('reads one entry back by its byte offset', function () {
    $error = $this->parser->parse($this->path, ['level' => 'error'], 1, 50)['entries'][0];
    $again = $this->parser->entryAt($this->path, $error['offset']);

    expect($again['message'])->toBe($error['message'])
        ->and($again['context'])->toBe($error['context'])
        ->and($this->parser->entryAt($this->path, $error['offset'] + 3))->toBeNull()
        ->and($this->parser->entryAt($this->path, -1))->toBeNull()
        ->and($this->parser->entryAt($this->path, 10_000_000))->toBeNull();
});

it('handles empty and missing files', function () {
    $empty = $this->writeLog('empty.log', '');

    expect($this->parser->parse($empty, [], 1, 50)['entries'])->toBe([])
        ->and($this->parser->parse(storage_path('logs/missing.log'), [], 1, 50)['total'])->toBe(0)
        ->and(array_sum($this->parser->stats($empty)))->toBe(0);
});

it('handles Windows line endings', function () {
    $path = $this->writeLog('crlf.log', str_replace("\n", "\r\n", $this->sampleLog()));
    $result = $this->parser->parse($path, [], 1, 50);

    expect($result['total'])->toBe(5)
        ->and($result['entries'][1]['context'])->toBe("    select * from users\n")
        ->and($result['entries'][0]['message'])->toBe('Payment service down');
});

it('keeps memory flat on a large file', function () {
    $line = "[2026-02-23 12:00:00] local.ERROR: Something broke {\"exception\":\"[object] (Exception(code: 0): x at /app/a.php:1)\n"
        . str_repeat("#1 /app/vendor/some/package/File.php(10): Foo->bar()\n", 20) . "\"}\n";
    $path = $this->writeLog('big.log', str_repeat($line, 20000)); // about 25 MB

    $before = memory_get_usage();
    $result = $this->parser->parse($path, [], 30, 500);
    $used = memory_get_usage() - $before;

    expect($result['total'])->toBe(20000)
        ->and($result['entries'])->toHaveCount(500)
        ->and($used)->toBeLessThan(40 * 1024 * 1024);
});
