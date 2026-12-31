<?php

use Illuminate\Support\Facades\File;
use Laxmidhar\LogLens\Services\LogParser;

beforeEach(function () {
    $this->parser = new LogParser();
    $this->path = $this->writeLog('live.log', "[2026-03-01 10:00:00] local.INFO: First\n");
    $this->size = filesize($this->path);
});

it('leaves a line that is still being written for the next Live check', function () {
    File::append($this->path, "[2026-03-01 10:01:00] local.INFO: Second\n[2026-03-01 10:02:00] local.ERR");

    $tail = $this->parser->tail($this->path, $this->size, []);
    expect($tail['count'])->toBe(1)
        ->and($tail['entries'][0]['message'])->toBe('Second');

    File::append($this->path, "OR: Third\n");
    $next = $this->parser->tail($this->path, $tail['size'], []);
    expect(array_column($next['entries'], 'message'))->toBe(['Third'])
        ->and($next['size'])->toBe(filesize($this->path));
});

it('reads only the end when a lot was written since the last Live check', function () {
    config(['loglens.live_max_bytes' => 5000]);
    $lines = array_map(fn ($i) => "[2026-03-01 11:00:00] local.INFO: Line {$i} " . str_repeat('x', 1000) . "\n", range(0, 399));
    File::append($this->path, implode('', $lines));

    $before = $this->parser->bytesRead();
    $tail = $this->parser->tail($this->path, $this->size, []);

    expect($tail['skipped'])->toBeTrue()
        ->and($tail['entries'][0]['message'])->toStartWith('Line 399 ')
        ->and($tail['count'])->toBeLessThan(15)
        ->and($tail['size'])->toBe(filesize($this->path))
        ->and($this->parser->bytesRead() - $before)->toBeLessThan(filesize($this->path) / 2);
});

it('puts the pattern limit back after a search, also when it stops halfway', function () {
    $limit = ini_get('pcre.backtrack_limit');
    $slow = ['search' => '(a+)+$', 'regex' => '1'];
    File::append($this->path, '[2026-03-01 10:03:00] local.INFO: ' . str_repeat('a', 5000) . "b\n");

    expect($this->parser->parse($this->path, $slow, 1, 10)['total'])->toBe(0)
        ->and(ini_get('pcre.backtrack_limit'))->toBe($limit);

    foreach ($this->parser->matching($this->path, ['search' => 'i', 'regex' => '1']) as $entry) {
        break;
    }
    unset($entry);
    gc_collect_cycles();
    expect(ini_get('pcre.backtrack_limit'))->toBe($limit);
});
