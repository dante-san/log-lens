<?php

use Laxmidhar\LogLens\Services\LogParser;

beforeEach(function () {
    $this->parser = new LogParser();
});

function firstPage(LogParser $parser, string $path, array $filters = []): array
{
    return $parser->parse($path, $filters, 1, 100);
}

it('reads Monolog JSON lines', function () {
    $path = $this->writeLog('json.log', implode("\n", [
        '{"message":"User signed in","context":{"user":7},"level":200,"level_name":"INFO","channel":"local","datetime":"2026-03-01T10:00:00.000000+00:00","extra":{}}',
        '{"message":"Order failed","context":{"order":1001,"exception":{"class":"RuntimeException","message":"Card declined","code":402,"file":"/var/www/app/Pay.php:31","trace":["/var/www/app/Http/Controllers/OrderController.php:22","/var/www/vendor/laravel/framework/src/Routing/Route.php:265"]}},"level":400,"level_name":"ERROR","channel":"production","datetime":"2026-03-01T10:05:00.000000+00:00","extra":{"ip":"203.0.113.9"}}',
        '',
    ]));

    expect($this->parser->formatFor($path)->name())->toBe('json');

    $result = firstPage($this->parser, $path);
    [$error, $info] = $result['entries'];

    expect($result['total'])->toBe(2)
        ->and($result['stats']['error'])->toBe(1)
        ->and($info)->toMatchArray(['level' => 'INFO', 'message' => 'User signed in', 'env' => 'local', 'extra' => ['user' => 7]])
        ->and($error['exception'])->toMatchArray(['class' => 'RuntimeException', 'file' => '/var/www/app/Pay.php', 'line' => 31, 'code' => 402])
        ->and($error['frames'])->toHaveCount(2)
        ->and($error['frames'][0])->toMatchArray(['file' => '/var/www/app/Http/Controllers/OrderController.php', 'line' => 22, 'vendor' => false])
        ->and($error['frames'][1]['vendor'])->toBeTrue()
        ->and($error['extra'])->toBe(['order' => 1001, 'extra' => ['ip' => '203.0.113.9']]);

    // Context values can be searched, and a download gives back the original lines.
    expect(firstPage($this->parser, $path, ['search' => '203.0.113.9'])['total'])->toBe(1);

    $text = '';
    foreach ($this->parser->matching($path, ['level' => 'info']) as $entry) {
        $text .= $this->parser->toText($entry);
    }
    expect($text)->toStartWith('{"message":"User signed in"')->toEndWith("}\n");
});

it('reads other JSON loggers with numeric levels and unix times', function () {
    $path = $this->writeLog('app.json.log', '{"msg":"Slow query","level":"warn","time":1772359200}' . "\n" . '{"msg":"Crash","level":50}' . "\n");

    $entries = firstPage($this->parser, $path)['entries'];

    expect($entries[1])->toMatchArray(['level' => 'WARNING', 'message' => 'Slow query'])
        ->and($entries[1]['timestamp'])->toStartWith('2026-03-01T')
        ->and($entries[0]['level'])->toBe('ERROR'); // 50 is "error" in pino and bunyan, the JSON loggers of Node
});

it('reads Nginx and Apache access logs, with levels from the status code', function () {
    $path = $this->writeLog('access.log', implode("\n", [
        '203.0.113.9 - - [01/Mar/2026:10:00:00 +0000] "GET / HTTP/1.1" 200 612 "-" "Mozilla/5.0"',
        '203.0.113.9 - bob [01/Mar/2026:10:00:05 +0530] "GET /users/42 HTTP/2.0" 404 153 "https://example.com/" "curl/8.0"',
        '198.51.100.4 - - [01/Mar/2026:10:01:00 +0000] "POST /api/orders HTTP/1.1" 502 0',
        '',
    ]));

    expect($this->parser->formatFor($path)->name())->toBe('access');

    $result = firstPage($this->parser, $path);
    [$bad, $missing, $ok] = $result['entries'];

    expect($result['stats'])->toMatchArray(['error' => 1, 'warning' => 1, 'info' => 1])
        ->and($ok)->toMatchArray(['message' => 'GET / 200', 'timestamp' => '2026-03-01T10:00:00+00:00'])
        ->and($missing['timestamp'])->toBe('2026-03-01T10:00:05+05:30')
        ->and($missing['extra'])->toMatchArray(['client' => '203.0.113.9', 'user' => 'bob', 'status' => 404, 'referrer' => 'https://example.com/', 'user_agent' => 'curl/8.0'])
        ->and($bad['message'])->toBe('POST /api/orders 502');

    // Requests that differ only by ids group together.
    $more = $this->writeLog('access2.log', implode("\n", [
        '203.0.113.9 - - [01/Mar/2026:10:00:00 +0000] "GET /users/1 HTTP/1.1" 404 1 "-" "-"',
        '203.0.113.9 - - [01/Mar/2026:10:00:01 +0000] "GET /users/2 HTTP/1.1" 404 1 "-" "-"',
        '',
    ]));
    expect($this->parser->parse($more, ['groups' => true], 1, 10)['groups'][0]['count'])->toBe(2);
});

it('reads Nginx error logs', function () {
    $path = $this->writeLog('error.log', implode("\n", [
        '2026/03/01 10:00:00 [warn] 12#12: *3 an upstream response is buffered, client: 203.0.113.9, server: example.com, request: "GET /big HTTP/1.1"',
        '2026/03/01 10:00:05 [crit] 12#12: *4 connect() to unix:/run/php/php8.3-fpm.sock failed (2: No such file or directory), client: 203.0.113.9, server: example.com',
        '',
    ]));

    expect($this->parser->formatFor($path)->name())->toBe('nginx-error');

    [$crit, $warn] = firstPage($this->parser, $path)['entries'];

    expect($crit['level'])->toBe('CRITICAL')
        ->and($warn['level'])->toBe('WARNING')
        ->and($warn['text'])->toBe('an upstream response is buffered')
        ->and($warn['extra'])->toMatchArray(['client' => '203.0.113.9', 'server' => 'example.com', 'request' => 'GET /big HTTP/1.1', 'connection' => 3]);
});

it('reads Apache error logs', function () {
    $path = $this->writeLog('apache_error.log', implode("\n", [
        '[Sun Mar 01 10:00:00.123456 2026] [core:error] [pid 1234:tid 5678] [client 203.0.113.9:51234] AH00124: Request exceeded the limit of 10 internal redirects',
        '[Sun Mar 01 10:00:05 2026] [mpm_event:notice] [pid 1:tid 2] AH00489: Apache/2.4.58 configured',
        '',
    ]));

    expect($this->parser->formatFor($path)->name())->toBe('apache-error');

    [$notice, $error] = firstPage($this->parser, $path)['entries'];

    expect($error)->toMatchArray(['level' => 'ERROR', 'env' => 'core', 'timestamp' => '2026-03-01 10:00:00'])
        ->and($error['extra'])->toMatchArray(['module' => 'core', 'client' => '203.0.113.9:51234'])
        ->and($notice['level'])->toBe('NOTICE');
});

it('reads PHP error logs with stack traces', function () {
    $path = $this->writeLog('php_errors.log', implode("\n", [
        '[01-Mar-2026 10:00:00 UTC] PHP Warning:  Undefined variable $user in /var/www/app/index.php on line 12',
        '[01-Mar-2026 10:00:05 UTC] PHP Fatal error:  Uncaught RuntimeException: Boom in /var/www/app/Jobs/Sync.php:44',
        'Stack trace:',
        '#0 /var/www/vendor/laravel/framework/src/Container.php(36): App\\Jobs\\Sync->handle()',
        '#1 {main}',
        '  thrown in /var/www/app/Jobs/Sync.php on line 44',
        '[01-Mar-2026 10:00:09] NOTICE: fpm is running, pid 1',
        '',
    ]));

    expect($this->parser->formatFor($path)->name())->toBe('php');

    [$fpm, $fatal, $warning] = firstPage($this->parser, $path)['entries'];

    expect($warning['level'])->toBe('WARNING')
        ->and($warning['exception'])->toMatchArray(['file' => '/var/www/app/index.php', 'line' => 12])
        ->and($fatal['level'])->toBe('CRITICAL')
        ->and($fatal['exception'])->toMatchArray(['class' => 'RuntimeException', 'message' => 'Boom', 'line' => 44])
        ->and($fatal['frames'])->toHaveCount(2)
        ->and($fatal['frames'][0]['vendor'])->toBeTrue()
        ->and($fpm['level'])->toBe('NOTICE');
});

it('picks Laravel for Laravel files and for files it can not place', function () {
    expect($this->parser->formatFor($this->writeLog('laravel.log', $this->sampleLog()))->name())->toBe('laravel')
        ->and($this->parser->formatFor($this->writeLog('empty.log', ''))->name())->toBe('laravel')
        ->and($this->parser->formatFor($this->writeLog('notes.txt', "just some notes\nnothing else\n"))->name())->toBe('laravel');
});

it('uses formats added in the config', function () {
    config(['loglens.formats' => [\Laxmidhar\LogLens\Tests\Fixtures\PipeFormat::class]]);
    $parser = new LogParser();

    $path = $this->writeLog('custom.log', "2026-03-01 10:00:00|ERROR|Disk full\n2026-03-01 10:00:01|INFO|Cleaned up\n");

    expect($parser->formatFor($path)->name())->toBe('pipe')
        ->and(array_column($parser->parse($path, [], 1, 10)['entries'], 'message'))->toBe(['Cleaned up', 'Disk full']);
});
