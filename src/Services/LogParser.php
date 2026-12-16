<?php

namespace Laxmidhar\LogLens\Services;

use Illuminate\Support\Facades\Cache;
use Laxmidhar\LogLens\Formats\LaravelFormat;
use Laxmidhar\LogLens\Formats\LogFormat;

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
     * Most distinct messages tracked for the grouped view. Anything past this is counted as "other".
     */
    public const MAX_GROUPS = 2000;

    private const SEVERE = ['emergency' => true, 'alert' => true, 'critical' => true, 'error' => true];

    /**
     * @var array<string, array<string, int>>
     */
    private array $statsMemo = [];

    /**
     * @var array<string, string> recent message => group hash, so repeated messages are hashed once
     */
    private array $hashMemo = [];

    /**
     * @var array<string, LogFormat>|null name => format, from config('loglens.formats')
     */
    private ?array $formats = null;

    /**
     * @var array<string, string> file path => format name
     */
    private array $formatMemo = [];

    /**
     * Parse one page of entries, newest first, reading the file once.
     *
     * Filters (all optional): level, search, regex (bool), date (Y-m-d), from / to (Y-m-d H:i), group (hash).
     * Search words must all appear; "-word" leaves entries out; "quoted words" match exactly.
     *
     * Each entry keeps the keys of 1.0 (timestamp, level, message, context) and adds
     * offset, env, text, context_json, exception, trace, frames and extra.
     *
     * @param array<string, mixed> $filters
     * @return array{entries: array<int, array<string, mixed>>, total:int, total_pages:int, current_page:int, stats: array<string, int>, groups: array<int, array<string, mixed>>, timeline: array<string, mixed>, error: ?string}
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
            $entry = $this->readAt($handle, $offset, $this->formatFor($filePath));

            return $entry === null ? null : $this->enrich($entry);
        } finally {
            fclose($handle);
        }
    }

    /**
     * Entries written after a byte position, newest first, for live updates.
     *
     * @param array<string, mixed> $filters
     * @return array{entries: array<int, array<string, mixed>>, count:int, size:int, reset:bool}
     */
    public function tail(string $filePath, int $after, array $filters, int $limit = 200): array
    {
        clearstatcache(true, $filePath);
        $size = is_file($filePath) ? (int) filesize($filePath) : 0;

        if ($after > $size) {
            // The file was emptied or rotated since the page loaded.
            return ['entries' => [], 'count' => 0, 'size' => $size, 'reset' => true];
        }

        $filters = $this->normaliseFilters($filters);
        $entries = [];
        $count = 0;

        if ($after < $size) {
            foreach ($this->entries($filePath, $after) as $entry) {
                if ($this->matchesBase($entry, $filters) && $this->matchesTime($entry, $filters)) {
                    $count++;
                    $entries[] = $entry;
                    if (count($entries) > $limit) {
                        array_shift($entries);
                    }
                }
            }
        }

        return [
            'entries' => array_map(fn ($entry) => $this->enrich($entry), array_reverse($entries)),
            'count' => $count,
            'size' => $size,
            'reset' => false,
        ];
    }

    /**
     * Every entry that passes the filters, oldest first. Used for "download filtered".
     *
     * @param array<string, mixed> $filters
     * @return \Generator<int, array<string, mixed>>
     */
    public function matching(string $filePath, array $filters): \Generator
    {
        $filters = $this->normaliseFilters($filters);

        foreach ($this->entries($filePath) as $entry) {
            if ($this->matchesBase($entry, $filters)
                && $this->matchesTime($entry, $filters)
                && ($filters['group'] === '' || $this->groupHash($entry) === $filters['group'])) {
                yield $entry;
            }
        }
    }

    /**
     * Turn an entry back into log text, as it was in the file.
     *
     * @param array<string, mixed> $entry
     */
    public function toText(array $entry): string
    {
        return $this->formatNamed($entry['format'] ?? 'laravel')->toText($entry);
    }

    /**
     * The formats Log Lens knows, from config('loglens.formats').
     *
     * @return array<string, LogFormat>
     */
    public function formats(): array
    {
        if ($this->formats !== null) {
            return $this->formats;
        }

        $formats = [];
        foreach ((array) config('loglens.formats', [LaravelFormat::class]) as $class) {
            $format = is_string($class) && class_exists($class) ? app($class) : $class;
            if ($format instanceof LogFormat) {
                $formats[$format->name()] = $format;
            }
        }

        if (!isset($formats['laravel'])) {
            $formats = ['laravel' => new LaravelFormat()] + $formats;
        }

        return $this->formats = $formats;
    }

    /**
     * The format of a file, picked by trying each format on its first lines. Laravel when nothing fits.
     */
    public function formatFor(string $filePath): LogFormat
    {
        if (isset($this->formatMemo[$filePath])) {
            return $this->formatNamed($this->formatMemo[$filePath]);
        }

        $formats = $this->formats();
        $lines = [];
        $handle = @fopen($filePath, 'r');
        if ($handle) {
            $read = 0;
            while (count($lines) < 30 && $read < 65536 && ($line = fgets($handle)) !== false) {
                $read += strlen($line);
                $line = rtrim($line, "\r\n");
                if (trim($line) !== '') {
                    $lines[] = $line;
                }
            }
            fclose($handle);
        }

        if ($lines === []) {
            return $formats['laravel'];
        }

        $best = 'laravel';
        $bestScore = 0;
        foreach ($formats as $name => $format) {
            $score = 0;
            foreach ($lines as $line) {
                if ($format->start($line) !== null) {
                    $score++;
                }
            }
            if ($score > $bestScore) {
                $best = $name;
                $bestScore = $score;
            }
        }

        $this->formatMemo[$filePath] = $best;

        return $formats[$best];
    }

    public function formatNamed(string $name): LogFormat
    {
        $formats = $this->formats();

        return $formats[$name] ?? $formats['laravel'];
    }

    /**
     * Stream every entry in file order, starting at a byte offset. Lines before the first entry are skipped.
     *
     * @return \Generator<int, array{timestamp:string, level:string, message:string, context:string, offset:int, env:string, raw:string, format:string}>
     */
    public function entries(string $filePath, int $start = 0): \Generator
    {
        $format = $this->formatFor($filePath);
        $name = $format->name();
        $fast = get_class($format) === LaravelFormat::class;

        $handle = @fopen($filePath, 'r');
        if (!$handle) {
            return;
        }

        try {
            if ($start > 0) {
                fseek($handle, $start);
            }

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

                if ($fast) {
                    // Laravel files are by far the most common, so skip the format call for them.
                    if ($line[0] === '[' && preg_match(self::HEADER_PATTERN, $line, $m)) {
                        if ($current !== null) {
                            yield $current;
                        }
                        $current = [
                            'timestamp' => $m[1], 'level' => strtoupper($m[3]), 'message' => $m[4], 'context' => '',
                            'offset' => (int) $offset, 'env' => $m[2], 'raw' => $line, 'format' => 'laravel',
                        ];
                    } elseif ($current !== null) {
                        $current['context'] .= $line . "\n";
                    }
                    continue;
                }

                $parts = $format->start($line);
                if ($parts !== null) {
                    if ($current !== null) {
                        yield $current;
                    }
                    $current = $this->makeEntry($parts, (int) $offset, $line, $name);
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
     * Short id shared by entries with the same level and the same message once numbers, ids and quoted values are removed.
     *
     * @param array<string, mixed> $entry
     */
    public function groupHash(array $entry): string
    {
        $key = $entry['level'] . '|' . $entry['message'];
        if (isset($this->hashMemo[$key])) {
            return $this->hashMemo[$key];
        }

        if (count($this->hashMemo) >= 5000) {
            $this->hashMemo = [];
        }

        return $this->hashMemo[$key] = substr(md5($this->signature($entry)), 0, 12);
    }

    /**
     * Check a search pattern before using it. Returns an error message, or null when it is fine.
     */
    public static function regexError(string $pattern): ?string
    {
        if ($pattern === '') {
            return null;
        }

        set_error_handler(static fn () => true);
        try {
            $ok = preg_match(self::regexFor($pattern), '') !== false;
        } finally {
            restore_error_handler();
        }

        return $ok ? null : 'This pattern is not valid, so it was searched as plain text.';
    }

    /**
     * @param array<string, mixed> $filters
     * @return array{entries: array<int, array<string, mixed>>, total:int, total_pages:int, current_page:int, stats: array<string, int>, groups: array<int, array<string, mixed>>, timeline: array<string, mixed>, error: ?string}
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
        $hours = [];
        $groups = [];
        $otherGroups = 0;

        foreach ($this->entries($filePath) as $entry) {
            $level = strtolower($entry['level']);
            if (isset($stats[$level])) {
                $stats[$level]++;
            }

            if (!$this->matchesBase($entry, $filters)) {
                continue;
            }

            // The timeline ignores the time filters, so it can be used to pick a time range.
            $time = $this->normalTime($entry['timestamp']);
            $hour = substr($time, 0, 13);
            if (!isset($hours[$hour])) {
                $hours[$hour] = ['total' => 0, 'error' => 0, 'warning' => 0];
            }
            $hours[$hour]['total']++;
            if (isset(self::SEVERE[$level])) {
                $hours[$hour]['error']++;
            } elseif ($level === 'warning') {
                $hours[$hour]['warning']++;
            }

            if (!$this->matchesTime($entry, $filters)) {
                continue;
            }

            if (!$filters['with_groups']) {
                $buffer[$total % $window] = $entry['offset'];
                $total++;
                continue;
            }

            $hash = $this->groupHash($entry);
            if (isset($groups[$hash])) {
                $groups[$hash]['count']++;
                $groups[$hash]['last'] = $entry['timestamp'];
                $groups[$hash]['last_offset'] = $entry['offset'];
            } elseif (count($groups) < self::MAX_GROUPS) {
                $groups[$hash] = [
                    'hash' => $hash,
                    'level' => $level,
                    'message' => mb_substr($this->messageOnly($entry['message']), 0, 300),
                    'count' => 1,
                    'first' => $entry['timestamp'],
                    'last' => $entry['timestamp'],
                    'last_offset' => $entry['offset'],
                ];
            } else {
                $otherGroups++;
            }

            if ($filters['group'] !== '' && $hash !== $filters['group']) {
                continue;
            }

            $buffer[$total % $window] = $entry['offset'];
            $total++;
        }

        $this->rememberStats($filePath, $stats);

        $groups = array_values($groups);
        usort($groups, fn ($a, $b) => [$b['count'], $b['last']] <=> [$a['count'], $a['last']]);

        $extra = [
            'groups' => array_slice($groups, 0, 100),
            'group_count' => count($groups),
            'other_groups' => $otherGroups,
            'timeline' => $this->timeline($hours),
            'error' => $filters['regex_error'],
        ];

        if ($total === 0) {
            return array_merge($this->emptyResult($stats), $extra);
        }

        $totalPages = (int) ceil($total / $perPage);

        if ($page > $totalPages) {
            // Asked for a page past the end: show the last (oldest) page, as 1.0 did.
            return $this->scan($filePath, $filters['raw'], $totalPages, $perPage);
        }

        // Matches with index (counting from the oldest) in [$from, $to] belong to this page.
        $to = $total - 1 - ($page - 1) * $perPage;
        $from = max(0, $to - $perPage + 1);

        $entries = [];
        $format = $this->formatFor($filePath);
        $handle = fopen($filePath, 'r');
        if ($handle) {
            try {
                for ($i = $to; $i >= $from; $i--) {
                    $entry = $this->readAt($handle, $buffer[$i % $window], $format);
                    if ($entry !== null) {
                        $entries[] = $this->enrich($entry);
                    }
                }
            } finally {
                fclose($handle);
            }
        }

        return array_merge([
            'entries' => $entries,
            'total' => $total,
            'total_pages' => $totalPages,
            'current_page' => $page,
            'stats' => $stats,
        ], $extra);
    }

    /**
     * Turn hourly counts into evenly spaced bars: hours for up to 3 days, days for up to 4 months, then months.
     *
     * @param array<string, array{total:int, error:int, warning:int}> $hours keyed "Y-m-d H"
     * @return array{unit: string, buckets: array<int, array<string, mixed>>, max: int}
     */
    private function timeline(array $hours): array
    {
        if ($hours === []) {
            return ['unit' => 'hour', 'buckets' => [], 'max' => 0];
        }

        ksort($hours);
        $first = strtotime(array_key_first($hours) . ':00:00');
        $last = strtotime(array_key_last($hours) . ':00:00');
        if ($first === false || $last === false) {
            return ['unit' => 'hour', 'buckets' => [], 'max' => 0];
        }

        $span = $last - $first;
        if ($span <= 48 * 3600) {
            $unit = 'hour';
        } elseif ($span <= 10 * 86400) {
            $unit = '6 hours';
        } elseif ($span <= 120 * 86400) {
            $unit = 'day';
        } else {
            $unit = 'month';
        }

        // Start of the bar a moment falls in, and the start of the bar after it.
        $startOf = static function (int $t) use ($unit): int {
            return match ($unit) {
                'hour' => (int) strtotime(date('Y-m-d H:00:00', $t)),
                '6 hours' => (int) strtotime(date('Y-m-d', $t) . sprintf(' %02d:00:00', intdiv((int) date('G', $t), 6) * 6)),
                'day' => (int) strtotime(date('Y-m-d', $t)),
                default => (int) strtotime(date('Y-m-01', $t)),
            };
        };
        $nextOf = static function (int $t) use ($unit): int {
            return (int) strtotime(match ($unit) {
                'hour' => '+1 hour',
                '6 hours' => '+6 hours',
                'day' => '+1 day',
                default => '+1 month',
            }, $t);
        };

        $merged = [];
        foreach ($hours as $hour => $counts) {
            $key = $startOf((int) strtotime($hour . ':00:00'));
            $merged[$key] = $merged[$key] ?? ['total' => 0, 'error' => 0, 'warning' => 0];
            foreach ($counts as $name => $value) {
                $merged[$key][$name] += $value;
            }
        }

        $buckets = [];
        $max = 0;
        for ($t = $startOf($first); $t <= $last; $t = $nextOf($t)) {
            $next = $nextOf($t);
            $counts = $merged[$t] ?? ['total' => 0, 'error' => 0, 'warning' => 0];
            $max = max($max, $counts['total']);
            $buckets[] = $counts + [
                'from' => date('Y-m-d\TH:i', $t),
                'to' => date('Y-m-d\TH:i', $next - 60),
                'label' => match ($unit) {
                    'hour', '6 hours' => date('M j, H:00', $t),
                    'day' => date('D, M j', $t),
                    default => date('F Y', $t),
                },
            ];
        }

        // Keep the newest 120 bars at most.
        $buckets = array_slice($buckets, -120);

        return ['unit' => $unit, 'buckets' => $buckets, 'max' => $max];
    }

    /**
     * @param resource $handle
     * @return array{timestamp:string, level:string, message:string, context:string, offset:int, env:string}|null
     */
    private function readAt($handle, int $offset, LogFormat $format): ?array
    {
        fseek($handle, $offset);
        $line = fgets($handle);
        if ($line === false) {
            return null;
        }

        $line = rtrim($line, "\r\n");
        $parts = $format->start($line);
        if ($parts === null) {
            return null;
        }

        $entry = $this->makeEntry($parts, $offset, $line, $format->name());

        while (($line = fgets($handle)) !== false) {
            $line = rtrim($line, "\r\n");
            if (trim($line) === '') {
                continue;
            }
            if ($format->start($line) !== null) {
                break;
            }
            $entry['context'] .= $line . "\n";
        }

        return $entry;
    }

    /**
     * @param array<string, string> $parts from LogFormat::start()
     * @return array{timestamp:string, level:string, message:string, context:string, offset:int, env:string, raw:string, format:string}
     */
    private function makeEntry(array $parts, int $offset, string $line, string $format): array
    {
        return [
            'timestamp' => $parts['timestamp'],
            'level' => strtoupper($parts['level']),
            'message' => $parts['message'],
            'context' => $parts['context'] ?? '',
            'offset' => $offset,
            'env' => $parts['env'] ?? '',
            'raw' => $line,
            'format' => $format,
        ];
    }

    /**
     * Add display helpers: a clean message (text), decoded JSON (context_json), exception details,
     * the stack trace as text (trace) and as a list of frames (frames), and other values (extra).
     *
     * @param array<string, mixed> $entry
     * @return array<string, mixed>
     */
    public function enrich(array $entry): array
    {
        return $this->formatNamed($entry['format'] ?? 'laravel')->enrich($entry, $this);
    }

    /**
     * Split a PHP stack trace into frames: "#3 /app/Foo.php(12): Foo->bar()".
     *
     * @return array<int, array{number:int, file:?string, line:?int, call:string, vendor:bool}>
     */
    public function frames(string $trace): array
    {
        if ($trace === '' || !str_contains($trace, '#0 ')) {
            return [];
        }

        $frames = [];
        foreach (explode("\n", $trace) as $line) {
            $line = trim($line);
            if (!preg_match('/^#(\d+)\s+(.*)$/', $line, $m)) {
                continue;
            }

            $rest = $m[2];
            $file = null;
            $lineNo = null;
            $call = $rest;

            if (preg_match('/^(.+?)\((\d+)\):\s*(.*)$/', $rest, $f)) {
                $file = $f[1];
                $lineNo = (int) $f[2];
                $call = $f[3];
            } elseif (preg_match('/^\[internal function\]:\s*(.*)$/', $rest, $f)) {
                $call = $f[1];
            }

            $normalised = $file !== null ? str_replace('\\', '/', $file) : '';

            $frames[] = [
                'number' => (int) $m[1],
                'file' => $file,
                'line' => $lineNo,
                'call' => $call,
                'vendor' => $file === null || str_contains($normalised, '/vendor/'),
            ];
        }

        return $frames;
    }

    /**
     * Everything the search and level filters look at. The time and group filters are separate so the
     * timeline and grouped view can show what the other filters let through.
     *
     * @param array<string, mixed> $entry
     * @param array<string, mixed> $filters
     */
    private function matchesBase(array $entry, array $filters): bool
    {
        if ($filters['level'] !== '' && $filters['level'] !== 'all' && strtolower($entry['level']) !== $filters['level']) {
            return false;
        }

        if ($filters['pattern'] === null && $filters['include'] === [] && $filters['exclude'] === []) {
            return true;
        }

        $haystack = $entry['message'] . "\n" . $entry['context'];

        if ($filters['pattern'] !== null) {
            return @preg_match($filters['pattern'], $haystack) === 1;
        }

        foreach ($filters['include'] as $term) {
            if (stripos($haystack, $term) === false) {
                return false;
            }
        }

        foreach ($filters['exclude'] as $term) {
            if (stripos($haystack, $term) !== false) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array<string, mixed> $entry
     * @param array<string, mixed> $filters
     */
    private function matchesTime(array $entry, array $filters): bool
    {
        if ($filters['date'] === '' && $filters['from'] === '' && $filters['to'] === '') {
            return true;
        }

        $time = $this->normalTime($entry['timestamp']);

        if ($filters['date'] !== '' && !str_starts_with($time, $filters['date'])) {
            return false;
        }
        if ($filters['from'] !== '' && strcmp($time, $filters['from']) < 0) {
            return false;
        }
        if ($filters['to'] !== '' && strcmp($time, $filters['to']) > 0) {
            return false;
        }

        return true;
    }

    /**
     * "2026-02-23T11:07:15.123+00:00" -> "2026-02-23 11:07:15", which sorts correctly as a string.
     */
    private function normalTime(string $timestamp): string
    {
        return str_replace('T', ' ', substr($timestamp, 0, 19));
    }

    /**
     * @param array<string, mixed> $entry
     */
    private function signature(array $entry): string
    {
        $text = $this->messageOnly($entry['message']);

        $text = preg_replace([
            '/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}/i', // uuids
            '/\b0x[0-9a-f]+\b/i',                                                // hex numbers
            '/\b[0-9a-f]{16,}\b/i',                                              // long hashes / tokens
            "/'[^']*'/",                                                         // 'quoted'
            '/"[^"]*"/',                                                         // "quoted"
            '/\d+(?:\.\d+)?/',                                                   // numbers
        ], ['*', '*', '*', "'*'", '"*"', '#'], $text) ?? $text;

        return strtolower($entry['level']) . '|' . mb_substr($text, 0, 300);
    }

    /**
     * The message without the JSON context Monolog adds at the end.
     */
    private function messageOnly(string $message): string
    {
        $cut = strpos($message, ' {"');
        if ($cut === false) {
            $cut = strpos($message, ' []');
        }

        return rtrim($cut === false ? $message : substr($message, 0, $cut));
    }

    /**
     * @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    private function normaliseFilters(array $filters): array
    {
        $search = trim((string) ($filters['search'] ?? ''));
        $useRegex = filter_var($filters['regex'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $regexError = $useRegex ? self::regexError($search) : null;

        $include = [];
        $exclude = [];
        $pattern = null;

        if ($search !== '' && $useRegex && $regexError === null) {
            $pattern = self::regexFor($search);
        } elseif ($search !== '') {
            [$include, $exclude] = self::searchTerms($search);
        }

        return [
            'raw' => $filters,
            'level' => strtolower(trim((string) ($filters['level'] ?? 'all'))),
            'include' => $include,
            'exclude' => $exclude,
            'pattern' => $pattern,
            'regex_error' => $regexError,
            'date' => trim((string) ($filters['date'] ?? '')),
            'from' => $this->normalBound((string) ($filters['from'] ?? ''), ':00'),
            'to' => $this->normalBound((string) ($filters['to'] ?? ''), ':59'),
            'group' => trim((string) ($filters['group'] ?? '')),
            // Grouping costs time on big files, so it only runs when the grouped view or a group filter needs it.
            'with_groups' => filter_var($filters['groups'] ?? false, FILTER_VALIDATE_BOOLEAN)
                || trim((string) ($filters['group'] ?? '')) !== '',
        ];
    }

    /**
     * "2026-02-23T10:30" -> "2026-02-23 10:30:00" (or :59 for the end of a range). A bare date gets 00:00 / 23:59.
     */
    private function normalBound(string $value, string $seconds): string
    {
        $value = trim(str_replace('T', ' ', $value));
        if ($value === '') {
            return '';
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return $value . ($seconds === ':00' ? ' 00:00:00' : ' 23:59:59');
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $value)) {
            return $value . $seconds;
        }

        return substr($value, 0, 19);
    }

    /**
     * Split a search into words to find and words to leave out: 'timeout "payment failed" -debug'.
     *
     * @return array{0: array<int, string>, 1: array<int, string>}
     */
    public static function searchTerms(string $search): array
    {
        $include = [];
        $exclude = [];

        preg_match_all('/(-?)"([^"]+)"|(-?)(\S+)/u', $search, $tokens, PREG_SET_ORDER);
        foreach ($tokens as $token) {
            $negative = ($token[1] ?? '') === '-' || ($token[3] ?? '') === '-';
            $term = ($token[2] ?? '') !== '' ? $token[2] : ($token[4] ?? '');
            if ($term === '' || $term === '-') {
                continue;
            }
            if ($negative) {
                $exclude[] = $term;
            } else {
                $include[] = $term;
            }
        }

        return [$include, $exclude];
    }

    /**
     * One pattern that finds what a search looks for, used to highlight matches. Null when there is nothing to find.
     */
    public static function highlightPattern(string $search, bool $regex): ?string
    {
        $search = trim($search);
        if ($search === '') {
            return null;
        }

        if ($regex && self::regexError($search) === null) {
            return self::regexFor($search);
        }

        [$include] = self::searchTerms($search);
        if ($include === []) {
            return null;
        }

        usort($include, fn ($a, $b) => strlen($b) <=> strlen($a));

        return '~' . implode('|', array_map(fn ($term) => preg_quote($term, '~'), $include)) . '~iu';
    }

    private static function regexFor(string $pattern): string
    {
        return '~' . str_replace('~', '\~', $pattern) . '~iu';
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
            'groups' => [],
            'group_count' => 0,
            'other_groups' => 0,
            'timeline' => ['unit' => 'hour', 'buckets' => [], 'max' => 0],
            'error' => null,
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
