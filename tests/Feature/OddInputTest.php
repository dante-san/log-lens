<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Laxmidhar\LogLens\LogLens;
use Laxmidhar\LogLens\Services\LogFiles;
use Laxmidhar\LogLens\Services\LogParser;

// Broken logs, made-up addresses and files that can't be written: none of these may end in an error page.

beforeEach(function () {
    $this->writeLog('laravel.log', $this->sampleLog());
    $this->parser = app(LogParser::class);
    $this->first = fn (string $name, array $filters = []) => $this->parser->parse(storage_path('logs/' . $name), $filters, 1, 50);
});

it('opens with values it does not expect in the address', function (string $query) {
    $this->get('/logs?' . $query)->assertOk()->assertSee('Payment service down');
    $this->get('/logs/api/entries?' . $query)->assertOk();
})->with([
    'search[]=a', 'from[]=a', 'to[]=a', 'date[]=a', 'level[]=a', 'group[]=a', 'hide[]=a', 'page[]=a', 'per_page[]=a', 'entry[]=a',
    'page=99999999999999999999&per_page=500', 'entry=99999999999999999999',
    'from=2026-13-45T99:99', 'to=2026-02-30', 'from=2026-02-20T25:00',
]);

it('answers 404 for an entry or Live check it can not read', function () {
    $this->getJson('/logs/entry?file=laravel.log&offset[]=1')->assertNotFound();
    $this->getJson('/logs/tail?file=laravel.log&after[]=1')->assertNotFound();
});

it('shows logs with broken bytes everywhere', function () {
    $this->writeLog('bytes.log', "[2026-02-20 09:00:00] local.ERROR: caf\xe9 broke\nmore \xff\xfe\n");

    $this->get('/logs?file=bytes.log')->assertOk()->assertSee('broke');
    $this->getJson('/logs/entry?file=bytes.log&offset=0')->assertOk()->assertJsonPath('entry.level', 'ERROR');
    $this->getJson('/logs/api/entries?file=bytes.log')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/logs/api/entries/0?file=bytes.log')->assertOk();
    expect(($this->first)('bytes.log', ['search' => 'bro.e', 'regex' => true])['total'])->toBe(1);
});

it('shows access log lines sent by port scanners', function () {
    $this->writeLog('access.log', '203.0.113.9 - - [23/Feb/2026:11:07:15 +0000] "\x16\x03\x01" 400 153 "-" "\xD0\xFF"' . "\n");

    $this->getJson('/logs/entry?file=access.log&offset=0')->assertOk()->assertSee('user_agent');
    $this->getJson('/logs/api/entries?file=access.log')->assertOk();
});

it('reads JSON logs with values of the wrong kind', function (string $line, string $level) {
    $this->writeLog('odd.log', $line . "\n");

    $this->get('/logs?file=odd.log')->assertOk();
    $this->getJson('/logs/entry?file=odd.log&offset=0')->assertOk()->assertJsonPath('entry.level', $level);
})->with([
    ['{"message":"a","level":{"x":1}}', 'INFO'],
    ['{"message":"a","level":-5}', 'EMERGENCY'],
    ['{"message":"a","level":"error","exception":{"class":["x"],"file":["y"],"message":{"z":1},"code":"E1"}}', 'ERROR'],
    ['{"message":"a","level":30,"time":1e400}', 'INFO'],
    ["{\"message\":\"caf\xe9\",\"level\":\"warn\"}", 'WARNING'],
]);

it('understands the times and number levels of other JSON loggers', function () {
    $this->writeLog('node.log', implode("\n", [
        '{"msg":"nano","level":60,"time":1771578000000000000}',
        '{"msg":"milli","level":40,"time":1771578000000}',
        '{"message":"monolog 1","level_name":"ERROR","datetime":{"date":"2026-02-20 10:00:00.000000","timezone":"UTC"}}',
    ]) . "\n");

    $entries = ($this->first)('node.log')['entries'];
    expect(array_column($entries, 'level'))->toBe(['ERROR', 'WARNING', 'CRITICAL'])
        ->and($entries[0]['timestamp'])->toStartWith('2026-02-20 10:00:00')
        ->and($entries[1]['timestamp'])->toStartWith('2026-02-20T')
        ->and($entries[2]['timestamp'])->toStartWith('2026-02-20T');
});

it('finds the exception when Laravel adds Context values or the message has several lines', function () {
    $exception = '{"exception":"[object] (RuntimeException(code: 0): Boom at /app/Foo.php:12)' . "\n[stacktrace]\n#0 /app/Bar.php(3): go()\n#1 {main}\n\"}";
    $this->writeLog('laravel.log', "[2026-02-20 09:00:00] local.ERROR: Boom {$exception} {\"trace_id\":\"abc\"}\n"
        . "[2026-02-20 09:00:01] local.ERROR: SQL broke: select *\n  from users {$exception}\n"
        . "[2026-02-20 09:00:02] local.ERROR: With {\"a\":1} []\n"
        . "[2026-02-20 09:00:03] local.ERROR: Plain [] []\n"
        . "[2026-02-20 09:00:04] local.ERROR: No JSON\n  a {\"b\n");

    [$none, $plain, $with, $sql, $context] = ($this->first)('laravel.log')['entries'];

    expect($context['text'])->toBe('Boom')
        ->and($context['exception']['class'])->toBe('RuntimeException')
        ->and($context['frames'])->toHaveCount(2)
        ->and($context['extra'])->toBe(['extra' => ['trace_id' => 'abc']])
        ->and($sql['text'])->toBe("SQL broke: select *\n  from users")
        ->and($sql['exception']['line'])->toBe(12)
        ->and($with['text'])->toBe('With')->and($with['extra'])->toBe(['a' => 1])
        ->and($plain['text'])->toBe('Plain')->and($plain['extra'])->toBeNull()
        ->and($none['text'])->toBe('No JSON')->and($none['trace'])->toBe('  a {"b');
});

it('reads the first entry of a file with a byte order mark, and channels with a dot', function (int $indexAfter) {
    config(['loglens.index_after_mb' => $indexAfter]);
    $this->writeLog('bom.log', "\xEF\xBB\xBF[2026-02-20 09:00:00] my.app.ERROR: First\n[2026-02-20 09:00:01] my.app.INFO: Second\n");
    $path = storage_path('logs/bom.log');

    foreach ([true, false] as $complete) {
        $result = $this->parser->page($path, [], 1, 10, $complete);
        expect(array_column($result['entries'], 'message'))->toBe(['Second', 'First'])
            ->and($result['entries'][1]['env'])->toBe('my.app');
    }
    expect($this->parser->entryAt($path, 0)['message'])->toBe('First');
})->with([0, 20]);

it('finds words in any language, in capitals or not', function () {
    $this->writeLog('words.log', "[2026-02-20 09:00:00] local.ERROR: ОШИБКА Éclair\n[2026-02-20 09:00:00] local.ERROR: other\n");

    expect(($this->first)('words.log', ['search' => 'ошибка éclair'])['total'])->toBe(1)
        ->and(($this->first)('words.log', ['search' => '-ошибка'])['total'])->toBe(1);
});

it('keeps the timeline when some entries have no real time', function () {
    $this->writeLog('times.log', "{\"message\":\"a\",\"level\":\"info\"}\n{\"message\":\"b\",\"level\":\"info\",\"time\":\"2026-99-99T09:00:00Z\"}\n"
        . "{\"message\":\"c\",\"level\":\"info\",\"time\":\"2026-02-20T09:00:00Z\"}\n{\"message\":\"d\",\"level\":\"info\",\"time\":\"2026-02-20T12:00:00Z\"}\n");

    expect(($this->first)('times.log')['timeline']['buckets'])->toHaveCount(4);
});

it('counts every entry in the timeline on days when the clock changes', function (string $zone, string $month, int $from) {
    $old = date_default_timezone_get();
    date_default_timezone_set($zone);
    try {
        $log = '';
        for ($i = 0; $i < 9 * 24; $i++) {
            $log .= sprintf("[2026-%s-%02d %02d:10:00] local.INFO: x\n", $month, $from + intdiv($i, 24), $i % 24);
        }
        $this->writeLog('clock.log', $log);
        $buckets = ($this->first)('clock.log')['timeline']['buckets'];
    } finally {
        date_default_timezone_set($old);
    }

    expect(array_sum(array_column($buckets, 'total')))->toBe(216)
        ->and($buckets[0]['from'])->toBe(sprintf('2026-%s-%02dT00:00', $month, $from));
})->with([['Africa/Cairo', '04', 20], ['America/Santiago', '09', 1], ['Europe/Berlin', '10', 20]]);

it('draws timeline bars against the highest bar on screen', function () {
    $log = str_repeat("[2005-01-01 10:00:00] local.INFO: x\n", 50);
    for ($year = 2006; $year <= 2026; $year++) {
        for ($month = 1; $month <= 12; $month++) {
            $log .= sprintf("[%d-%02d-01 10:00:00] local.INFO: x\n", $year, $month);
        }
    }
    $this->writeLog('years.log', $log);

    expect(($this->first)('years.log')['timeline'])->toMatchArray(['max' => 1, 'unit' => 'month']);
});

it('leaves out the oldest files, not the newest, when there are too many', function () {
    config(['loglens.max_files' => 2]);
    foreach ([1, 2, 3] as $day) {
        touch($this->writeLog("daily-{$day}.log", "x\n"), time() + $day * 100);
    }

    expect(array_column((new LogFiles())->all(), 'name'))->toBe(['daily-3.log', 'daily-2.log']);
});

it('opens a file with two dots in its name', function () {
    $this->writeLog('a..b.log', "[2026-02-20 09:00:00] local.ERROR: two dots\n");

    $this->get('/logs?file=a..b.log')->assertOk()->assertSee('two dots');
});

it('takes real logs that look like another type, and refuses files that are not text', function () {
    $send = fn (string $name, string $body) => $this->post('/logs/upload', [
        'logFile' => UploadedFile::fake()->createWithContent($name, $body),
    ], ['Accept' => 'application/json']);

    $send('app.log', "{\"message\":\"a\",\"level\":\"info\"}\n{\"message\":\"b\",\"level\":\"info\"}\n")->assertOk();
    $send('program.log', "MZ\x90\x00\x03\x00\x00")->assertStatus(422)->assertJsonPath('errors.logFile.0', __('loglens::messages.upload_not_text'));
    expect($send('page.php.log', "<?php echo 1;\n")->assertOk()->json('filename'))->toStartWith('page_php-');
});

it('says so when a file can not be emptied', function () {
    $path = storage_path('logs/laravel.log');
    chmod($path, 0444);
    if (is_writable($path)) {
        chmod($path, 0666);
        $this->markTestSkipped('This user may write to any file.');
    }

    try {
        $this->post('/logs/clear/laravel.log')->assertRedirect()->assertSessionHas('error');
        $this->artisan('loglens:clear', ['--force' => true])->assertFailed();
        expect(filesize($path))->toBeGreaterThan(0);
    } finally {
        chmod($path, 0666);
    }
});

it('removes the saved counts of a file that is emptied or deleted', function () {
    config(['loglens.index_after_mb' => 0]);
    $saved = fn () => count(glob(storage_path('framework/cache/loglens/*.idx')) ?: []);
    $count = fn () => $this->parser->page(storage_path('logs/laravel.log'), [], 1, 10);

    $count();
    expect($saved())->toBe(1);
    $this->post('/logs/clear/laravel.log');
    expect($saved())->toBe(0);

    File::put(storage_path('logs/laravel.log'), $this->sampleLog());
    $count();
    $this->post('/logs/delete/laravel.log');
    expect($saved())->toBe(0);
});

it('gives long searches and downloads of big files the time they need', function (Closure $read) {
    config(['loglens.index_after_mb' => 0]);
    $old = ini_get('max_execution_time');
    set_time_limit(100);
    try {
        $read($this->parser, storage_path('logs/laravel.log'));
        expect(ini_get('max_execution_time'))->toBe('0');
    } finally {
        set_time_limit((int) $old);
    }
})->with([
    'search' => [fn ($parser, $path) => $parser->page($path, ['search' => 'payment'], 1, 10)],
    'download' => [fn ($parser, $path) => iterator_to_array($parser->matching($path, ['level' => 'error']))],
]);

it('does not take a visit limit for a login check', function () {
    config(['loglens.middleware' => ['web', 'throttle:60,1']]);
    expect(LogLens::isProtected())->toBeFalse();

    config(['loglens.middleware' => ['web', 'auth']]);
    expect(LogLens::isProtected())->toBeTrue();
});
