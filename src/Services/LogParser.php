<?php

namespace Laxmidhar\LogLens\Services;

use Illuminate\Support\Facades\Cache;

class LogParser
{
    /**
     * PSR-3 levels, most severe first.
     */
    public const LEVELS = ['emergency', 'alert', 'critical', 'error', 'warning', 'notice', 'info', 'debug'];

    /**
     * Matches the first line of a Laravel / Monolog line-formatted entry, for example
     * "[2026-02-23 11:07:15] local.ERROR: message" or "[2026-02-23T11:07:15.123456+00:00] production.INFO: message".
     */
    public const HEADER_PATTERN = '/^\[(\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:?\d{2})?)\]\s+(?:([\w\-]+)\.)?(\w+):\s?(.*)$/';

    /**
     * @var array<string, array<string, int>>
     */
    private array $statsMemo = [];

    /**
     * Parse one page of entries, newest first, reading the file once.
     *
     * Each entry keeps the keys of 1.0 (timestamp, level, message, context) and adds
     * offset, env, text, context_json and exception.
     *
     * @param array{level?:string,search?:string,date?:string} $filters
     * @return array{entries: array<int, array<string, mixed>>, total:int, total_pages:int, current_page:int, stats: array<string, int>}
     */
    public function parse(string $filePath, array $filters, int $page, int $perPage): array
    {
        $page = max(1, $page);
        $perPage = max(1, $perPage);

        if (!is_file($filePath) || filesize($filePath) === 0) {
            return $this->emptyResult();
        }

        $ttl = (int) config('loglens.cache_ttl', 0);
        if ($ttl > 0) {
            $key = 'loglens:' . md5(implode('|', [
                $filePath, filesize($filePath), filemtime($filePath), json_encode($filters), $page, $perPage,
            ]));

            $result = Cache::remember($key, $ttl, fn () => $this->scan($filePath, $filters, $page, $perPage));
            $this->rememberStats($filePath, $result['stats']);

            return $result;
        }

        return $this->scan($filePath, $filters, $page, $perPage);
    }

    /**
     * Count entries per level for the whole file. Re-uses the counts from parse() when the file has not changed.
     *
     * @return array<string, int> keys error, warning, info, debug (as in 1.0) plus notice, critical, alert, emergency
     */
    public function stats(string $filePath): array
    {
        $stats = $this->blankStats();

        if (!is_file($filePath) || filesize($filePath) === 0) {
            return $stats;
        }

        $memoKey = $this->memoKey($filePath);
        if (isset($this->statsMemo[$memoKey])) {
            return $this->statsMemo[$memoKey];
        }

        foreach ($this->entries($filePath) as $entry) {
            $level = strtolower($entry['level']);
            if (isset($stats[$level])) {
                $stats[$level]++;
            }
        }

        $this->rememberStats($filePath, $stats);

        return $stats;
    }

    /**
     * Read the single entry that starts at a byte offset, with its full context.
     *
     * @return array<string, mixed>|null
     */
    public function entryAt(string $filePath, int $offset): ?array
    {
        if ($offset < 0 || !is_file($filePath) || $offset >= filesize($filePath)) {
            return null;
        }

        $handle = fopen($filePath, 'r');
        if (!$handle) {
            return null;
        }

        try {
            $entry = $this->readAt($handle, $offset);

            return $entry === null ? null : $this->enrich($entry);
        } finally {
            fclose($handle);
        }
    }

    /**
     * @param resource $handle
     * @return array{timestamp:string, level:string, message:string, context:string, offset:int, env:string}|null
     */
    private function readAt($handle, int $offset): ?array
    {
        fseek($handle, $offset);
        $line = fgets($handle);
        if ($line === false || !preg_match(self::HEADER_PATTERN, rtrim($line, "\r\n"), $matches)) {
            return null;
        }

        $entry = $this->makeEntry($matches, $offset);

        while (($line = fgets($handle)) !== false) {
            $line = rtrim($line, "\r\n");
            if ($line !== '' && $line[0] === '[' && preg_match(self::HEADER_PATTERN, $line)) {
                break;
            }
            if (trim($line) !== '') {
                $entry['context'] .= $line . "\n";
            }
        }

        return $entry;
    }

    /**
     * Stream every entry in file order. Lines before the first header are skipped.
     *
     * @return \Generator<int, array{timestamp:string, level:string, message:string, context:string, offset:int, env:string}>
     */
    public function entries(string $filePath): \Generator
    {
        $handle = @fopen($filePath, 'r');
        if (!$handle) {
            return;
        }

        try {
            $current = null;
            while (true) {
                $offset = ftell($handle);
                $line = fgets($handle);
                if ($line === false) {
                    break;
                }

                $line = rtrim($line, "\r\n");
                if (trim($line) === '') {
                    continue;
                }

                if ($line[0] === '[' && preg_match(self::HEADER_PATTERN, $line, $matches)) {
                    if ($current !== null) {
                        yield $current;
                    }
                    $current = $this->makeEntry($matches, (int) $offset);
                } elseif ($current !== null) {
                    $current['context'] .= $line . "\n";
                }
            }

            if ($current !== null) {
                yield $current;
            }
        } finally {
            fclose($handle);
        }
    }

    /**
     * @param array{level?:string,search?:string,date?:string} $filters
     * @return array{entries: array<int, array<string, mixed>>, total:int, total_pages:int, current_page:int, stats: array<string, int>}
     */
    private function scan(string $filePath, array $filters, int $page, int $perPage): array
    {
        $stats = $this->blankStats();
        $filters = $this->normaliseFilters($filters);

        // Newest first: page 1 is the last $perPage matches in the file. Keep a rolling window of the
        // byte offsets of the last ($page * $perPage) matches, so one pass gives both the total and the
        // page; only the entries on the page are read again, by offset.
        $window = $page * $perPage;
        $buffer = [];
        $total = 0;

        foreach ($this->entries($filePath) as $entry) {
            $level = strtolower($entry['level']);
            if (isset($stats[$level])) {
                $stats[$level]++;
            }

            if (!$this->matches($entry, $filters)) {
                continue;
            }

            $buffer[$total % $window] = $entry['offset'];
            $total++;
        }

        $this->rememberStats($filePath, $stats);

        if ($total === 0) {
            return $this->emptyResult($stats);
        }

        $totalPages = (int) ceil($total / $perPage);

        if ($page > $totalPages) {
            // Asked for a page past the end: show the last (oldest) page, as 1.0 did.
            return $this->scan($filePath, $filters, $totalPages, $perPage);
        }

        // Matches with index (counting from the oldest) in [$from, $to] belong to this page.
        $to = $total - 1 - ($page - 1) * $perPage;
        $from = max(0, $to - $perPage + 1);

        $entries = [];
        $handle = fopen($filePath, 'r');
        if ($handle) {
            try {
                for ($i = $to; $i >= $from; $i--) {
                    $entry = $this->readAt($handle, $buffer[$i % $window]);
                    if ($entry !== null) {
                        $entries[] = $this->enrich($entry);
                    }
                }
            } finally {
                fclose($handle);
            }
        }

        return [
            'entries' => $entries,
            'total' => $total,
            'total_pages' => $totalPages,
            'current_page' => $page,
            'stats' => $stats,
        ];
    }

    /**
     * @param array<int, string> $matches
     * @return array{timestamp:string, level:string, message:string, context:string, offset:int, env:string}
     */
    private function makeEntry(array $matches, int $offset): array
    {
        return [
            'timestamp' => $matches[1],
            'level' => strtoupper($matches[3]),
            'message' => $matches[4],
            'context' => '',
            'offset' => $offset,
            'env' => $matches[2] ?? '',
        ];
    }

    /**
     * Add display helpers: a clean message (text), decoded trailing JSON (context_json) and exception details.
     *
     * @param array<string, mixed> $entry
     * @return array<string, mixed>
     */
    public function enrich(array $entry): array
    {
        $entry['text'] = $entry['message'];
        $entry['context_json'] = null;
        $entry['exception'] = null;

        $message = (string) $entry['message'];
        $context = rtrim((string) $entry['context'], "\n");

        // Monolog writes "message {json}" with the JSON possibly running over several lines.
        $start = strpos($message, ' {');
        $tries = 0;
        while ($start !== false && $tries < 5) {
            $candidate = substr($message, $start + 1) . ($context !== '' ? "\n" . $context : '');
            $decoded = json_decode(str_replace(["\r\n", "\n"], '\n', $candidate), true);

            if (is_array($decoded)) {
                $entry['text'] = rtrim(substr($message, 0, $start));
                $entry['context_json'] = $decoded;
                break;
            }

            $start = strpos($message, ' {', $start + 2);
            $tries++;
        }

        $exception = is_array($entry['context_json']) ? ($entry['context_json']['exception'] ?? null) : null;
        if (is_string($exception)
            && preg_match('/^\[object\] \(([^\s(]+)\(code: (-?\d+)\): (.*) at (.+?):(\d+)\)/s', $exception, $m)) {
            $entry['exception'] = [
                'class' => $m[1],
                'code' => (int) $m[2],
                'message' => $m[3],
                'file' => $m[4],
                'line' => (int) $m[5],
            ];
        }

        // What to show under "Stack trace" and "Details" in the entry view.
        $entry['trace'] = is_string($exception) ? rtrim($exception) : $context;
        $extra = $entry['context_json'];
        if (is_array($extra) && is_string($exception)) {
            unset($extra['exception']);
        }
        $entry['extra'] = is_array($extra) && $extra !== [] ? $extra : null;

        return $entry;
    }

    /**
     * @param array{level:string,search:string,date:string} $filters
     * @param array<string, mixed> $entry
     */
    private function matches(array $entry, array $filters): bool
    {
        if ($filters['level'] !== '' && $filters['level'] !== 'all' && strtolower($entry['level']) !== $filters['level']) {
            return false;
        }

        if ($filters['date'] !== '' && !str_starts_with($entry['timestamp'], $filters['date'])) {
            return false;
        }

        if ($filters['search'] !== '') {
            $haystack = $entry['message'] . "\n" . $entry['context'];
            if (stripos($haystack, $filters['search']) === false) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array<string, mixed> $filters
     * @return array{level:string,search:string,date:string}
     */
    private function normaliseFilters(array $filters): array
    {
        return [
            'level' => strtolower(trim((string) ($filters['level'] ?? 'all'))),
            'search' => trim((string) ($filters['search'] ?? '')),
            'date' => trim((string) ($filters['date'] ?? '')),
        ];
    }

    /**
     * @return array<string, int>
     */
    private function blankStats(): array
    {
        // 1.0 keys first so code that reads them keeps working.
        return [
            'error' => 0, 'warning' => 0, 'info' => 0, 'debug' => 0,
            'emergency' => 0, 'alert' => 0, 'critical' => 0, 'notice' => 0,
        ];
    }

    /**
     * @param array<string, int>|null $stats
     */
    private function emptyResult(?array $stats = null): array
    {
        return [
            'entries' => [],
            'total' => 0,
            'total_pages' => 1,
            'current_page' => 1,
            'stats' => $stats ?? $this->blankStats(),
        ];
    }

    /**
     * @param array<string, int> $stats
     */
    private function rememberStats(string $filePath, array $stats): void
    {
        $this->statsMemo = [$this->memoKey($filePath) => $stats];
    }

    private function memoKey(string $filePath): string
    {
        clearstatcache(true, $filePath);

        return $filePath . '|' . filesize($filePath) . '|' . filemtime($filePath);
    }
}
