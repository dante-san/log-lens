<?php

use Illuminate\Support\Facades\File;
use Laxmidhar\LogLens\Services\LogParser;

/*
 * Speed and memory numbers on big files. Not part of the normal test run:
 *
 *     vendor/bin/pest --group=bench
 *
 * LOGLENS_BENCH_MB     size of the biggest Laravel log, in MB (default 50; a 5 MB log is always measured too)
 * LOGLENS_BENCH_LABEL  name of the run, used in the file name (default "local")
 *
 * Results go to build/bench-{label}.md. Only public methods that 1.4.0 already had are used, so the
 * same file can measure an older version.
 */

/**
 * Write a Laravel log of about $megabytes MB: mostly info and debug lines, 8% errors with a stack
 * trace, 12% warnings and one critical entry in 2000, spread evenly through the file.
 *
 * @return array{mid: string}
 */
function benchWriteLaravelLog(string $path, int $megabytes): array
{
    $frames = [];
    for ($i = 0; $i < 28; $i++) {
        $frames[] = $i % 4 === 0
            ? '#' . $i . ' /var/www/app/Services/Service' . $i . '.php(' . (20 + $i) . '): App\\\\Services\\\\Service' . $i . '->handle()'
            : '#' . $i . ' /var/www/vendor/laravel/framework/src/Illuminate/Pipeline/Pipeline.php(' . (100 + $i) . '): Illuminate\\\\Pipeline\\\\Pipeline->Illuminate\\\\Pipeline\\\\{closure}()';
    }
    $trace = "[stacktrace]\n" . implode("\n", $frames) . "\n#28 {main}\n\"} \n";

    $errors = ['Payment %d failed', 'Could not reach billing service after %d tries', 'Order %d could not be saved', 'Mail to user %d bounced', 'SQLSTATE[23000]: Integrity constraint violation for id %d'];
    $warnings = ['Slow query took %d ms', 'Cache miss for key user:%d', 'Rate limit almost reached for client %d'];
    $debugs = ['Query ran in %d ms', 'Job %d picked up'];
    $infos = ['User %d signed in', 'Queue job %d done', 'Webhook %d received', 'Report %d built'];

    $handle = fopen($path, 'w');
    $target = $megabytes * 1048576;
    $written = 0;
    $buffer = '';
    $time = strtotime('2026-03-01 00:00:00');
    $mid = '';

    for ($i = 0; $written + strlen($buffer) < $target; $i++) {
        $time += 1 + ($i % 3);
        $stamp = date('Y-m-d H:i:s', $time);
        $slot = $i % 100;

        if ($i % 2000 === 1999) {
            $message = sprintf('Database connection lost after %d retries', $i % 7);
            $buffer .= "[$stamp] production.CRITICAL: $message {\"exception\":\"[object] (PDOException(code: 2002): $message at /var/www/app/Database/Connector.php:61)\n$trace";
        } elseif ($slot < 8) {
            $message = sprintf($errors[$i % count($errors)], $i);
            $buffer .= "[$stamp] production.ERROR: $message {\"userId\":" . ($i % 5000) . ",\"exception\":\"[object] (RuntimeException(code: 0): $message at /var/www/app/Services/PaymentService.php:88)\n$trace";
        } elseif ($slot < 20) {
            $buffer .= "[$stamp] production.WARNING: " . sprintf($warnings[$i % count($warnings)], $i) . "\n";
        } elseif ($slot < 40) {
            $buffer .= "[$stamp] production.DEBUG: " . sprintf($debugs[$i % count($debugs)], $i) . "\n";
            if ($i % 10 === 0) {
                $buffer .= "    select * from orders\n    where user_id = " . ($i % 5000) . "\n";
            }
        } else {
            $buffer .= "[$stamp] production.INFO: " . sprintf($infos[$i % count($infos)], $i)
                . ' {"user_id":' . ($i % 5000) . ',"ip":"203.0.113.' . ($i % 250) . '"} ' . "\n";
        }

        if ($mid === '' && $written + strlen($buffer) >= $target / 2) {
            $mid = date('Y-m-d\TH:00', $time);
        }

        if (strlen($buffer) > 1048576) {
            fwrite($handle, $buffer);
            $written += strlen($buffer);
            $buffer = '';
        }
    }

    fwrite($handle, $buffer);
    fclose($handle);

    return ['mid' => $mid];
}

/**
 * Write Monolog JSON lines, about $megabytes MB.
 */
function benchWriteJsonLog(string $path, int $megabytes): void
{
    $handle = fopen($path, 'w');
    $target = $megabytes * 1048576;
    $written = 0;
    $buffer = '';
    $time = strtotime('2026-03-01 00:00:00');
    $levels = [200 => 'INFO', 100 => 'DEBUG', 300 => 'WARNING', 400 => 'ERROR'];

    for ($i = 0; $written + strlen($buffer) < $target; $i++) {
        $time += 1 + ($i % 3);
        $code = array_keys($levels)[$i % 4 === 3 && $i % 12 !== 3 ? 0 : $i % 4];
        $buffer .= json_encode([
            'message' => 'Order ' . $i . ' handled by worker ' . ($i % 9),
            'context' => ['order_id' => $i, 'user_id' => $i % 5000],
            'level' => $code,
            'level_name' => $levels[$code],
            'channel' => 'production',
            'datetime' => date('Y-m-d\TH:i:s', $time) . '.000000+00:00',
            'extra' => [],
        ]) . "\n";

        if (strlen($buffer) > 1048576) {
            fwrite($handle, $buffer);
            $written += strlen($buffer);
            $buffer = '';
        }
    }

    fwrite($handle, $buffer);
    fclose($handle);
}

/**
 * Run one step with a fresh parser, as a new request would, and note time, extra memory and bytes read.
 *
 * @param array<int, array<int, mixed>> $rows
 */
function benchStep(array &$rows, string $name, callable $run, ?callable $note = null): mixed
{
    app()->forgetInstance(LogParser::class);
    $parser = new LogParser();
    gc_collect_cycles();
    if (function_exists('memory_reset_peak_usage')) {
        memory_reset_peak_usage();
    }
    $before = memory_get_usage();
    $start = hrtime(true);

    $result = $run($parser);

    $ms = (hrtime(true) - $start) / 1e6;
    $memory = max(0, memory_get_peak_usage() - $before);
    $read = method_exists($parser, 'bytesRead') ? $parser->bytesRead() : null;
    $rows[] = [$name, $ms, $memory, $read, $note ? $note($result) : ''];

    return $result;
}

/**
 * @param array<int, array<int, mixed>> $rows
 */
function benchTable(string $title, array $rows): string
{
    $mb = fn (?int $bytes) => $bytes === null ? '–' : number_format($bytes / 1048576, 1);
    $lines = ["### $title", '', '| Step | Time (ms) | Extra memory (MB) | Read (MB) | Notes |', '|---|---:|---:|---:|---|'];
    foreach ($rows as [$name, $ms, $memory, $read, $note]) {
        $lines[] = sprintf('| %s | %s | %s | %s | %s |', $name, number_format($ms, 1), $mb($memory), $mb($read), $note);
    }

    return implode("\n", $lines) . "\n";
}

it('measures speed and memory on big files', function () {
    $label = getenv('LOGLENS_BENCH_LABEL') ?: 'local';
    $biggest = max(5, (int) (getenv('LOGLENS_BENCH_MB') ?: 50));
    $sizes = array_values(array_unique([5, $biggest]));
    $report = "# Log Lens bench: $label\n\nPHP " . PHP_VERSION . ', ' . php_uname('s') . ', ' . date('Y-m-d H:i') . "\n\n";

    foreach ($sizes as $size) {
        $path = storage_path("logs/bench-$size.log");
        $made = hrtime(true);
        $info = benchWriteLaravelLog($path, $size);
        $report .= sprintf("Wrote bench-%d.log (%s MB) in %.1f s.\n\n", $size, number_format(filesize($path) / 1048576, 1), (hrtime(true) - $made) / 1e9);
        $file = basename($path);
        $rows = [];
        $html = fn ($response) => number_format(strlen($response->getContent()) / 1024) . ' KB HTML';
        $count = fn ($result) => count($result['entries']) . ' entries' . (isset($result['total']) ? ', total ' . number_format($result['total']) : '');

        benchStep($rows, 'GET /logs, first visit', fn () => $this->get("/logs?file=$file"), $html);
        benchStep($rows, 'Count the file (index build or full read)', fn (LogParser $p) => $p->page($path, [], 1, 100), $count);
        benchStep($rows, 'GET /logs, fill request', fn () => $this->withHeader('X-LogLens-Fill', '1')->get("/logs?file=$file"), $html);
        $this->flushHeaders();
        benchStep($rows, 'GET /logs, 500 per page', fn () => $this->withHeader('X-LogLens-Fill', '1')->get("/logs?file=$file&per_page=500"), $html);
        $this->flushHeaders();
        benchStep($rows, 'Page 1', fn (LogParser $p) => $p->page($path, [], 1, 100), $count);
        benchStep($rows, 'Page 200', fn (LogParser $p) => $p->page($path, [], 200, 100), $count);
        benchStep($rows, 'Critical, page 1', fn (LogParser $p) => $p->page($path, ['level' => 'critical'], 1, 100), $count);
        benchStep($rows, 'Error, page 1', fn (LogParser $p) => $p->page($path, ['level' => 'error'], 1, 100), $count);
        benchStep($rows, 'Six hours in the middle', fn (LogParser $p) => $p->page($path, ['from' => $info['mid'], 'to' => substr($info['mid'], 0, 11) . sprintf('%02d', min(23, (int) substr($info['mid'], 11, 2) + 5)) . ':59'], 1, 100), $count);
        $groups = benchStep($rows, 'Grouped view', fn (LogParser $p) => $p->page($path, ['groups' => true], 1, 100), fn ($r) => count($r['groups']) . ' groups');
        benchStep($rows, 'One group, page 2', fn (LogParser $p) => $p->page($path, ['group' => $groups['groups'][0]['hash']], 2, 100), $count);
        benchStep($rows, 'Search "payment failed", page 1', fn (LogParser $p) => $p->page($path, ['search' => 'payment failed'], 1, 100), $count);
        benchStep($rows, 'Search "payment failed", page 2', fn (LogParser $p) => $p->page($path, ['search' => 'payment failed'], 2, 100), $count);
        benchStep($rows, 'Search "payment failed", again', fn (LogParser $p) => $p->page($path, ['search' => 'payment failed'], 1, 100), $count);
        benchStep($rows, 'Search with a pattern, page 1', fn (LogParser $p) => $p->page($path, ['search' => 'billing.*tries', 'regex' => '1'], 1, 100), $count);
        $error = (new LogParser())->page($path, ['level' => 'error'], 1, 1)['entries'][0]['offset'];
        benchStep($rows, 'One entry (detail panel)', fn (LogParser $p) => $p->entryAt($path, $error), fn ($e) => strlen((string) $e['context']) . ' bytes of trace');

        $before = filesize($path);
        benchWriteLaravelLog($path . '.more', 1);
        File::append($path, File::get($path . '.more'));
        File::delete($path . '.more');
        benchStep($rows, 'Live: 1 MB of new lines', fn (LogParser $p) => $p->tail($path, $before, []), fn ($r) => $r['count'] . ' new entries');
        benchStep($rows, 'Page 1 after the file grew', fn (LogParser $p) => $p->page($path, [], 1, 100), $count);

        $report .= benchTable("Laravel log, $size MB", $rows) . "\n";
        File::delete($path);
    }

    $json = storage_path('logs/bench-json.log');
    $jsonSize = min(50, $biggest);
    benchWriteJsonLog($json, $jsonSize);
    $rows = [];
    benchStep($rows, 'Count the file (index build or full read)', fn (LogParser $p) => $p->page($json, [], 1, 100), fn ($r) => 'total ' . number_format((int) $r['total']));
    benchStep($rows, 'Page 1', fn (LogParser $p) => $p->page($json, [], 1, 100));
    benchStep($rows, 'Error, page 1', fn (LogParser $p) => $p->page($json, ['level' => 'error'], 1, 100));
    benchStep($rows, 'Search "worker 3", page 1', fn (LogParser $p) => $p->page($json, ['search' => 'worker 3'], 1, 100));
    $report .= benchTable("JSON log, $jsonSize MB", $rows) . "\n";

    $folder = dirname(__DIR__, 2) . '/build';
    File::ensureDirectoryExists($folder);
    File::put("$folder/bench-$label.md", $report);

    expect(File::exists("$folder/bench-$label.md"))->toBeTrue();
})->group('bench');
