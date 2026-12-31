<?php

use Illuminate\Support\Facades\File;
use Laxmidhar\LogLens\Services\LogParser;

/**
 * A made-up log with many entries over a few days: several levels, repeated messages with changing
 * numbers (for groups) and stack traces under some entries.
 */
function bigLog(int $count = 1200, int $startHour = 0): string
{
    $levels = ['INFO', 'DEBUG', 'ERROR', 'WARNING', 'INFO', 'CRITICAL', 'NOTICE'];
    $messages = ['Payment %d failed', 'User %d signed in', 'Cache miss for key user:%d', 'Queue job %d done', 'Slow query took %d ms'];
    $lines = [];
    for ($i = 0; $i < $count; $i++) {
        $time = date('Y-m-d H:i:s', strtotime('2026-03-01 00:00:00') + ($startHour * 3600) + $i * 180);
        $level = $levels[$i % count($levels)];
        $lines[] = sprintf('[%s] production.%s: %s', $time, $level, sprintf($messages[$i % count($messages)], $i));
        if ($i % 7 === 0) {
            $lines[] = '[stacktrace]';
            $lines[] = '#0 /var/www/app/Jobs/Run.php(' . $i . '): handle()';
            $lines[] = '#1 {main}';
        }
    }

    return implode("\n", $lines) . "\n";
}

/**
 * The parts of a result that must be the same whichever way the file was read.
 */
function comparable(array $result): array
{
    return [
        'offsets' => array_column($result['entries'], 'offset'),
        'contexts' => array_column($result['entries'], 'context'),
        'total' => $result['total'],
        'total_pages' => $result['total_pages'],
        'current_page' => $result['current_page'],
        'stats' => $result['stats'],
        'timeline' => $result['timeline'],
        'groups' => array_map(fn ($g) => [$g['hash'], $g['level'], $g['count'], $g['first'], $g['last']], $result['groups']),
        'group_count' => $result['group_count'],
    ];
}

beforeEach(function () {
    $this->parser = new LogParser();
    $this->path = $this->writeLog('big.log', bigLog());
});

it('gives the same pages with the saved index as with one full read', function (array $filters, int $page) {
    config(['loglens.index_after_mb' => 1000]);
    $plain = (new LogParser())->page($this->path, $filters, $page, 25);

    config(['loglens.index_after_mb' => 0]);
    $indexed = (new LogParser())->page($this->path, $filters, $page, 25);
    // Twice: the second time the index is read back from disk.
    $again = (new LogParser())->page($this->path, $filters, $page, 25);

    expect($plain['total'])->toBeGreaterThan(0)
        ->and(comparable($indexed))->toBe(comparable($plain))
        ->and(comparable($again))->toBe(comparable($plain))
        ->and($indexed['ready'])->toBeTrue();
})->with([
    'everything' => [[], 1],
    'a later page' => [[], 7],
    'past the last page' => [[], 999],
    'one level' => [['level' => 'error'], 2],
    'a search' => [['search' => 'payment -debug'], 2],
    'a time range' => [['from' => '2026-03-01T10:00', 'to' => '2026-03-02T03:59'], 2],
    'a day' => [['date' => '2026-03-02'], 1],
    'level and time' => [['level' => 'info', 'from' => '2026-03-01T05:00'], 1],
    'grouped view' => [['groups' => true], 1],
    'grouped view for one level' => [['groups' => true, 'level' => 'critical'], 1],
    'two levels' => [['level' => 'error,critical'], 1],
    'two levels, a later page' => [['level' => 'critical, warning'], 6],
    'two levels, past the last page' => [['level' => 'error,critical'], 999],
    'two levels and time' => [['level' => 'error,info', 'from' => '2026-03-01T05:00'], 2],
    'grouped view for two levels' => [['groups' => true, 'level' => 'error,critical'], 1],
]);

it('leaves hidden groups out, with the saved index and with one full read', function (array $filters, int $page) {
    config(['loglens.index_after_mb' => 1000]);
    $all = (new LogParser())->page($this->path, ['groups' => true], 1, 25);
    $hide = $all['groups'][0]['hash'] . ',' . $all['groups'][3]['hash'];
    $plain = (new LogParser())->page($this->path, $filters + ['hide' => $hide], $page, 25);

    config(['loglens.index_after_mb' => 0]);
    $indexed = (new LogParser())->page($this->path, $filters + ['hide' => $hide], $page, 25);
    $quick = (new LogParser())->page($this->path, $filters + ['hide' => $hide], $page, 25, false);

    if ($filters === []) {
        expect($plain['total'])->toBe($all['total'] - $all['groups'][0]['count'] - $all['groups'][3]['count']);
    }
    expect(comparable($indexed))->toBe(comparable($plain))
        // The level counts are for the whole file, as with a search.
        ->and($plain['stats'])->toBe($all['stats'])
        ->and(array_column($quick['entries'], 'offset'))->toBe(array_column($plain['entries'], 'offset'))
        ->and(array_intersect(array_column($plain['groups'], 'hash'), explode(',', $hide)))->toBe([]);
})->with([
    'all entries' => [[], 1],
    'a later page' => [[], 5],
    'with two levels' => [['level' => 'info,error'], 2],
    'grouped view' => [['groups' => true], 1],
]);

it('reads one group from the index', function () {
    config(['loglens.index_after_mb' => 1000]);
    $hash = (new LogParser())->page($this->path, ['groups' => true], 1, 25)['groups'][0]['hash'];
    $plain = (new LogParser())->page($this->path, ['group' => $hash], 2, 25);

    config(['loglens.index_after_mb' => 0]);
    $indexed = (new LogParser())->page($this->path, ['group' => $hash], 2, 25);

    expect(array_column($indexed['entries'], 'offset'))->toBe(array_column($plain['entries'], 'offset'))
        ->and($indexed['total'])->toBe($plain['total'])
        ->and($indexed['total_pages'])->toBe($plain['total_pages']);
});

it('shows the newest entries before the file is counted', function (array $filters, int $page) {
    config(['loglens.index_after_mb' => 1000]);
    $plain = (new LogParser())->page($this->path, $filters, $page, 25);

    // No time to build the index: the page is read from the end of the file.
    config(['loglens.index_after_mb' => 0, 'loglens.quick_catch_up' => 0]);
    $quick = (new LogParser())->page($this->path, $filters, $page, 25, false);

    expect($quick['ready'])->toBeFalse()
        ->and($quick['total'])->toBeNull()
        ->and(array_column($quick['entries'], 'offset'))->toBe(array_column($plain['entries'], 'offset'))
        ->and(array_column($quick['entries'], 'context'))->toBe(array_column($plain['entries'], 'context'))
        ->and($quick['has_older'])->toBe($page < $plain['total_pages']);
})->with([
    'everything' => [[], 1],
    'a later page' => [[], 4],
    'the last page' => [[], 48],
    'one level' => [['level' => 'warning'], 1],
    'a search' => [['search' => '"signed in"'], 2],
    'a time range' => [['from' => '2026-03-02T00:00', 'to' => '2026-03-02T05:59'], 1],
]);

it('keeps the counts up to date as the file grows, reading only what was added', function () {
    config(['loglens.index_after_mb' => 0]);
    $first = (new LogParser())->page($this->path, [], 1, 25);

    File::append($this->path, "[2026-03-05 10:00:00] production.ERROR: Brand new problem\n#0 {main}\n");
    // A line still being written is left for later.
    File::append($this->path, '[2026-03-05 10:00:01] production.ERROR: Half writ');

    $second = (new LogParser())->page($this->path, [], 1, 25);

    expect($second['total'])->toBe($first['total'] + 1)
        ->and($second['stats']['error'])->toBe($first['stats']['error'] + 1)
        ->and($second['entries'][0]['message'])->toBe('Brand new problem')
        ->and($second['entries'][0]['context'])->toContain('#0 {main}');

    File::append($this->path, "ten\n");
    $third = (new LogParser())->page($this->path, [], 1, 25);

    expect($third['total'])->toBe($first['total'] + 2)
        ->and($third['entries'][0]['message'])->toBe('Half written');
});

it('counts again when the file is emptied or replaced', function () {
    config(['loglens.index_after_mb' => 0]);
    (new LogParser())->page($this->path, [], 1, 25);

    File::put($this->path, "[2026-04-01 08:00:00] local.INFO: Fresh start\n");
    $emptied = (new LogParser())->page($this->path, [], 1, 25);

    expect($emptied['total'])->toBe(1)
        ->and($emptied['entries'][0]['message'])->toBe('Fresh start');

    // A different file of the same or bigger size.
    File::put($this->path, bigLog(1300, 5));
    $replaced = (new LogParser())->page($this->path, [], 1, 25);

    config(['loglens.index_after_mb' => 1000]);
    expect(comparable($replaced))->toBe(comparable((new LogParser())->page($this->path, [], 1, 25)));
});

it('reads backwards the same entries as forwards', function (string $contents) {
    $path = $this->writeLog('both-ways.log', $contents);
    $parser = new LogParser();

    $forward = array_reverse(iterator_to_array($parser->entries($path), false));
    $backward = iterator_to_array($parser->entriesBackward($path), false);

    expect($backward)->toBe($forward)->and(count($forward))->toBeGreaterThan(1);
})->with([
    'laravel' => [bigLog(300)],
    'windows line endings' => [str_replace("\n", "\r\n", bigLog(300))],
    'longer than one read' => [bigLog(9000)],
    'longer than one read, windows line endings' => [str_replace("\n", "\r\n", bigLog(9000))],
    'json lines' => [implode("\n", array_map(fn ($i) => json_encode([
        'message' => "Job $i done", 'level_name' => $i % 3 ? 'INFO' : 'ERROR', 'channel' => 'local',
        'datetime' => date('Y-m-d\TH:i:s.000000+00:00', 1772359200 + $i), 'context' => [], 'extra' => [],
    ]), range(1, 120))) . "\n"],
    'access log' => [implode("\n", array_map(fn ($i) => '203.0.113.' . ($i % 250) . ' - - [01/Mar/2026:10:' . sprintf('%02d', $i % 60) . ':00 +0000] "GET /page/' . $i . ' HTTP/1.1" ' . ($i % 9 ? 200 : 500) . ' 512 "-" "curl"', range(1, 150))) . "\n"],
]);

it('finds old pages of a file longer than one read', function () {
    File::put($this->path, bigLog(9000));
    config(['loglens.index_after_mb' => 1000]);
    $plain = (new LogParser())->page($this->path, ['level' => 'error'], 30, 25);

    config(['loglens.index_after_mb' => 0, 'loglens.quick_catch_up' => 0]);
    $quick = (new LogParser())->page($this->path, ['level' => 'error'], 30, 25, false);
    config(['loglens.quick_catch_up' => 8388608]);
    $indexed = (new LogParser())->page($this->path, ['level' => 'error'], 30, 25);

    expect(array_column($quick['entries'], 'offset'))->toBe(array_column($plain['entries'], 'offset'))
        ->and(comparable($indexed))->toBe(comparable($plain));
});

it('shows a big file first and fills in the counts on a second request', function () {
    config(['loglens.index_after_mb' => 0, 'loglens.quick_catch_up' => 0]);

    $this->get('/logs?file=big.log&per_page=25')
        ->assertOk()
        ->assertSee('data-ready="0"', false)
        ->assertSee('Counting entries')
        ->assertSee('Slow query took 1199 ms');

    $this->withHeader('X-LogLens-Fill', '1')->get('/logs?file=big.log&per_page=25')
        ->assertOk()
        ->assertSee('data-ready="1"', false)
        ->assertDontSee('Counting entries')
        ->assertSee('data-fill="levels"', false)
        ->assertSee('data-fill="pager"', false)
        ->assertSee('<strong>1,200</strong>', false);

    // The index is saved now, so the next visit is complete at once.
    config(['loglens.quick_catch_up' => 8388608]);
    $this->get('/logs?file=big.log&per_page=25')->assertSee('data-ready="1"', false);
});
