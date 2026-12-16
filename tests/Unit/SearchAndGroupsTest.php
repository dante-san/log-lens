<?php

use Laxmidhar\LogLens\Services\LogParser;

beforeEach(function () {
    $this->parser = new LogParser();
    $this->path = $this->writeLog('app.log', implode("\n", [
        '[2026-03-01 10:00:00] local.ERROR: Order 1001 failed for user 7 {"order":1001}',
        '[2026-03-01 10:20:00] local.ERROR: Order 1002 failed for user 9 {"order":1002}',
        '[2026-03-01 11:05:00] local.WARNING: Payment timeout after 30s',
        '[2026-03-01 12:30:00] local.INFO: Payment received for order 1003',
        '[2026-03-01 12:45:00] local.ERROR: Connection refused to "db-1"',
        '[2026-03-01 13:00:00] local.ERROR: Connection refused to "db-2"',
        '[2026-03-01 13:10:00] local.DEBUG: debug payment trace',
        '',
    ]));
});

function totalFor(LogParser $parser, string $path, array $filters): int
{
    return $parser->parse($path, $filters, 1, 100)['total'];
}

it('needs every search word, leaves out -words and matches "quoted words" exactly', function () {
    expect(totalFor($this->parser, $this->path, ['search' => 'payment']))->toBe(3)
        ->and(totalFor($this->parser, $this->path, ['search' => 'payment order']))->toBe(1)
        ->and(totalFor($this->parser, $this->path, ['search' => 'payment -debug']))->toBe(2)
        ->and(totalFor($this->parser, $this->path, ['search' => '"payment timeout"']))->toBe(1)
        ->and(totalFor($this->parser, $this->path, ['search' => '"timeout payment"']))->toBe(0);
});

it('searches with a pattern, and falls back to plain text when the pattern is broken', function () {
    expect(totalFor($this->parser, $this->path, ['search' => 'order 100[12]', 'regex' => '1']))->toBe(2)
        ->and(totalFor($this->parser, $this->path, ['search' => 'timeout|refused', 'regex' => '1']))->toBe(3);

    $broken = $this->parser->parse($this->path, ['search' => 'order (', 'regex' => '1'], 1, 100);
    expect($broken['error'])->toContain('not valid')
        ->and($broken['total'])->toBe(0);
});

it('filters by a from / to time range, and still by date', function () {
    expect(totalFor($this->parser, $this->path, ['from' => '2026-03-01T11:00', 'to' => '2026-03-01T12:59']))->toBe(3)
        ->and(totalFor($this->parser, $this->path, ['from' => '2026-03-01T13:00']))->toBe(2)
        ->and(totalFor($this->parser, $this->path, ['to' => '2026-03-01T10:00']))->toBe(1)
        ->and(totalFor($this->parser, $this->path, ['date' => '2026-03-01']))->toBe(7)
        ->and(totalFor($this->parser, $this->path, ['date' => '2026-03-02']))->toBe(0);
});

it('groups messages that differ only in numbers and quoted values', function () {
    $result = $this->parser->parse($this->path, ['groups' => true], 1, 100);
    $groups = collect($result['groups'])->keyBy('message');

    expect($result['group_count'])->toBe(5)
        ->and($result['groups'][0]['count'])->toBe(2)
        ->and($groups['Order 1001 failed for user 7']['count'])->toBe(2)
        ->and($groups['Order 1001 failed for user 7']['last'])->toBe('2026-03-01 10:20:00')
        ->and($groups['Connection refused to "db-1"']['count'])->toBe(2);

    $hash = $groups['Connection refused to "db-1"']['hash'];
    $only = $this->parser->parse($this->path, ['group' => $hash], 1, 100);

    expect($only['total'])->toBe(2)
        ->and(array_column($only['entries'], 'message'))->toBe(['Connection refused to "db-2"', 'Connection refused to "db-1"']);
});

it('only groups when asked to', function () {
    expect($this->parser->parse($this->path, [], 1, 100)['groups'])->toBe([]);
});

it('counts entries per hour for the timeline, ignoring the time filter', function () {
    $timeline = $this->parser->parse($this->path, ['from' => '2026-03-01T13:00'], 1, 100)['timeline'];

    expect($timeline['unit'])->toBe('hour')
        ->and(array_column($timeline['buckets'], 'total'))->toBe([2, 1, 2, 2])
        ->and(array_column($timeline['buckets'], 'error'))->toBe([2, 0, 1, 1])
        ->and($timeline['buckets'][0]['from'])->toBe('2026-03-01T10:00')
        ->and($timeline['buckets'][0]['to'])->toBe('2026-03-01T10:59')
        ->and($timeline['max'])->toBe(2);
});

it('uses bigger bars for longer spans and fills the gaps', function () {
    $path = $this->writeLog('week.log', "[2026-03-01 10:00:00] local.INFO: a\n[2026-03-03 20:00:00] local.INFO: b\n");
    $timeline = $this->parser->parse($path, [], 1, 100)['timeline'];

    expect($timeline['unit'])->toBe('6 hours')
        ->and($timeline['buckets'])->toHaveCount(11)
        ->and($timeline['buckets'][0]['from'])->toBe('2026-03-01T06:00')
        ->and($timeline['buckets'][0]['to'])->toBe('2026-03-01T11:59')
        ->and(array_sum(array_column($timeline['buckets'], 'total')))->toBe(2);

    $path = $this->writeLog('month.log', "[2026-03-01 10:00:00] local.INFO: a\n[2026-03-20 10:00:00] local.INFO: b\n");
    $timeline = $this->parser->parse($path, [], 1, 100)['timeline'];

    expect($timeline['unit'])->toBe('day')
        ->and($timeline['buckets'])->toHaveCount(20);
});

it('splits a stack trace into frames and marks vendor code', function () {
    $frames = $this->parser->frames(implode("\n", [
        '[object] (Exception(code: 0): x at /app/a.php:1)',
        '[stacktrace]',
        '#0 /var/www/app/Http/Controllers/UserController.php(57): App\\Foo->bar()',
        '#1 [internal function]: App\\Foo->baz()',
        '#2 /var/www/vendor/laravel/framework/src/Route.php(265): Illuminate\\Routing\\Route->run()',
        '#3 {main}',
    ]));

    expect($frames)->toHaveCount(4)
        ->and($frames[0])->toMatchArray(['number' => 0, 'file' => '/var/www/app/Http/Controllers/UserController.php', 'line' => 57, 'call' => 'App\\Foo->bar()', 'vendor' => false])
        ->and($frames[1])->toMatchArray(['file' => null, 'call' => 'App\\Foo->baz()', 'vendor' => true])
        ->and($frames[2]['vendor'])->toBeTrue()
        ->and($frames[3]['call'])->toBe('{main}');
});

it('returns entries written after a byte position, newest first', function () {
    $size = filesize($this->path);
    file_put_contents($this->path, "[2026-03-01 14:00:00] local.ERROR: New one\n[2026-03-01 14:01:00] local.INFO: Newer one\n", FILE_APPEND);

    $tail = $this->parser->tail($this->path, $size, []);
    expect($tail['count'])->toBe(2)
        ->and(array_column($tail['entries'], 'message'))->toBe(['Newer one', 'New one'])
        ->and($tail['size'])->toBe(filesize($this->path))
        ->and($tail['reset'])->toBeFalse();

    expect($this->parser->tail($this->path, $size, ['level' => 'error'])['count'])->toBe(1)
        ->and($this->parser->tail($this->path, filesize($this->path), [])['count'])->toBe(0);

    file_put_contents($this->path, '');
    expect($this->parser->tail($this->path, $size, [])['reset'])->toBeTrue();
});

it('writes matching entries back out as log text', function () {
    $text = '';
    foreach ($this->parser->matching($this->path, ['level' => 'warning']) as $entry) {
        $text .= $this->parser->toText($entry);
    }

    expect($text)->toBe("[2026-03-01 11:05:00] local.WARNING: Payment timeout after 30s\n");
});
