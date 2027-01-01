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
    public const HEADER_PATTERN = '/^\[(\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:?\d{2})?)\]\s+(?:([\w\-.]+)\.)?(\w+):\s?(.*)$/';

    /**
     * Most distinct messages tracked for the grouped view. Anything past this is counted as "other".
     */
    public const MAX_GROUPS = 2000;

    private const SEVERE = ['emergency' => true, 'alert' => true, 'critical' => true, 'error' => true];

    /** Bytes read at a time when reading a file backwards. */
    private const CHUNK = 262144;

    /** The index keeps the place of every this-many-th entry, so any page is a short read away. */
    private const MARK_EVERY = 256;

    /** New bytes a quick page reads to bring a saved index up to date. More than this waits for the full request. */
    private const QUICK_CATCH_UP = 8388608;

    /** Bump when the index layout changes, so old index files are rebuilt. */
    private const INDEX_VERSION = 2;

    /** Highest page number that is looked up, so a made-up address can't overflow the sums below. */
    private const MAX_PAGE = 1000000000;

    /** Some editors put these bytes at the start of a file. */
    private const BOM = "\xEF\xBB\xBF";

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

    /** Bytes read from log files by this parser, see bytesRead(). */
    private int $bytesRead = 0;

    /** Most new bytes one Live check reads. When more was written since the last check, only the end is read. */
    private const LIVE_MAX_BYTES = 8388608;

    /** Backtracking limit for search patterns, so one bad pattern can't keep a request busy for long. */
    private const PATTERN_BACKTRACK_LIMIT = 100000;

    /**
     * Parse one page of entries, newest first, reading the file once.
     *
     * Filters (all optional): level (one, or several with commas: "error,critical"), search, regex (bool),
     * date (Y-m-d), from / to (Y-m-d H:i), group (hash), hide (hashes of groups to leave out, with commas).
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
        $page = min(self::MAX_PAGE, max(1, $page));
        $perPage = max(1, $perPage);

        if (!is_file($filePath) || filesize($filePath) === 0) {
            return $this->emptyResult();
        }

        $ttl = (int) config('loglens.cache_ttl', 0);
        if ($ttl > 0) {
            $key = 'loglens:' . md5(implode('|', [
                $filePath, filesize($filePath), filemtime($filePath), serialize($filters), $page, $perPage,
            ]));

            $result = Cache::remember($key, $ttl, fn () => $this->page($filePath, $filters, $page, $perPage));
            $this->rememberStats($filePath, $result['stats']);

            return $result;
        }

        return $this->page($filePath, $filters, $page, $perPage);
    }

    /**
     * One page of entries, newest first, plus the counts around it.
     *
     * Files under the index_after_mb setting are read in one pass, as parse() always did. Bigger files use
     * a saved index (counts per level and hour, the place of every 256th entry, groups) that only reads the
     * lines added since the last visit, so most pages need just a few small reads.
     *
     * The first visit to a big file has no index yet. With $complete false the page is then read from the
     * end of the file, which is quick, and "ready" is false: total and total_pages are null, and stats,
     * timeline and groups may be null or empty, until the same page is asked for with $complete true.
     * "has_older" then tells whether older entries exist.
     *
     * @param array<string, mixed> $filters
     * @return array<string, mixed> the keys of parse(), plus ready (bool) and has_older (bool)
     */
    public function page(string $filePath, array $filters, int $page, int $perPage, bool $complete = true): array
    {
        $page = min(self::MAX_PAGE, max(1, $page));
        $perPage = max(1, $perPage);
        $done = ['ready' => true, 'has_older' => false];

        clearstatcache(true, $filePath);
        if (!is_file($filePath) || filesize($filePath) === 0) {
            return $this->emptyResult() + $done;
        }

        if (filesize($filePath) < $this->indexAfter()) {
            return $this->scan($filePath, $filters, $page, $perPage) + $done;
        }

        $f = $this->normaliseFilters($filters);
        $searching = $this->isSearch($f);
        $timed = $f['date'] !== '' || $f['from'] !== '' || $f['to'] !== '';

        $index = $this->index($filePath, $complete);
        if ($index === null) {
            return $this->quick($filePath, $f, $page, $perPage, null);
        }

        $known = ['stats' => $this->statsOf($index), 'error' => $f['regex_error']] + $done;
        if (!$searching) {
            $known['timeline'] = $this->timeline($this->hoursOf($index, $f['levels']));
        }

        if ($complete && ($searching || $timed || $f['group'] !== '')) {
            $this->allowTime();
        }

        // A search can match anything, so only a full read gives its count.
        if ($searching) {
            return $complete
                ? array_merge($this->scan($filePath, $filters, $page, $perPage), $known)
                : $this->quick($filePath, $f, $page, $perPage, $index);
        }

        // A time range: only the part of the file written in those hours is read.
        if ($timed) {
            [$start, $end] = $this->window($index, $f);
            if ($start === null) {
                return array_merge($this->emptyResult(), $known);
            }
            if (!$complete && $end - $start > $this->indexAfter()) {
                return $this->quick($filePath, $f, $page, $perPage, $index, $start, $end);
            }

            return array_merge($this->scan($filePath, $filters, $page, $perPage, $start, $end), $known);
        }

        // One group: only the part between its first and last entry is read.
        if ($f['group'] !== '') {
            $group = $index['groups'][$f['group']] ?? null;
            if ($group === null) {
                // Past the group limit, so not in the index.
                return $complete
                    ? array_merge($this->scan($filePath, $filters, $page, $perPage), $known)
                    : $this->quick($filePath, $f, $page, $perPage, $index);
            }

            $total = $this->hasLevel($f['levels'], $group['level']) ? (int) $group['count'] : 0;
            $page = min($page, max(1, (int) ceil($total / $perPage)));
            $found = $total === 0 ? ['entries' => []] : $this->fromEnd(
                $filePath, $f, $page, $perPage, (int) $group['first_offset'], $this->entryEnd($filePath, (int) $group['last_offset'])
            );

            return array_merge($this->emptyResult(), $this->result($found['entries'], $total, $page, $perPage), $known, $this->groupList($index, $f['levels']));
        }

        $total = $f['levels'] === [] ? (int) $index['count'] : (int) array_sum(array_intersect_key($index['levels'], $f['levels']));
        $page = min($page, max(1, (int) ceil($total / $perPage)));
        if ($total === 0) {
            $entries = [];
        } elseif (count($f['levels']) > 1) {
            // The saved places are kept per level and can't be combined, so count back from the end.
            $entries = $this->fromEnd($filePath, $f, $page, $perPage, 0, (int) $index['pos'])['entries'];
        } else {
            $entries = $this->readByMarks($filePath, $index, (string) (array_key_first($f['levels']) ?? '*'), $page, $perPage, $total);
        }

        return array_merge(
            $this->emptyResult(),
            $this->result($entries, $total, $page, $perPage),
            $known,
            $f['with_groups'] ? $this->groupList($index, $f['levels']) : []
        );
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

        if (filesize($filePath) >= $this->indexAfter()) {
            return $this->statsOf($this->index($filePath, true) ?? []);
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
     * Only full lines are read: a line still being written waits for the next check, and "size" (the
     * position to ask from next time) stops before it. When more than 8 MB was written since $after,
     * only the end of it is read. "skipped" is true then, and when more than $limit entries matched.
     *
     * @param array<string, mixed> $filters
     * @return array{entries: array<int, array<string, mixed>>, count:int, size:int, reset:bool, skipped:bool}
     */
    public function tail(string $filePath, int $after, array $filters, int $limit = 200): array
    {
        clearstatcache(true, $filePath);
        $size = is_file($filePath) ? (int) filesize($filePath) : 0;

        if ($after > $size) {
            // The file was emptied or rotated since the page loaded.
            return ['entries' => [], 'count' => 0, 'size' => $size, 'reset' => true, 'skipped' => false];
        }

        $end = max($after, $this->lastLineEnd($filePath, $size));
        $start = $after;
        $skipped = false;
        $max = max(1, (int) config('loglens.live_max_bytes', self::LIVE_MAX_BYTES));
        if ($end - $start > $max) {
            $start = $end - $max;
            $skipped = true;
        }

        $filters = $this->normaliseFilters($filters);
        $entries = [];
        $count = 0;

        if ($start < $end) {
            $limits = $this->limitPatterns($filters);
            try {
                foreach ($this->entries($filePath, $start, $end) as $entry) {
                    if ($this->matchesBase($entry, $filters) && $this->matchesTime($entry, $filters)
                        && ($filters['group'] === '' || $this->groupHash($entry) === $filters['group'])) {
                        $count++;
                        $entries[] = $entry;
                        if (count($entries) > $limit) {
                            array_shift($entries);
                        }
                    }
                }
            } finally {
                $this->restorePatternLimit($limits);
            }
        }

        return [
            'entries' => array_map(fn ($entry) => $this->enrich($entry), array_reverse($entries)),
            'count' => $count,
            'size' => $end,
            'reset' => false,
            'skipped' => $skipped || $count > $limit,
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
        $limits = $this->limitPatterns($filters);
        if (is_file($filePath) && filesize($filePath) >= $this->indexAfter()) {
            $this->allowTime();
        }

        try {
            foreach ($this->entries($filePath) as $entry) {
                if ($this->matchesBase($entry, $filters)
                    && $this->matchesTime($entry, $filters)
                    && ($filters['group'] === '' || $this->groupHash($entry) === $filters['group'])) {
                    yield $entry;
                }
            }
        } finally {
            $this->restorePatternLimit($limits);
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
                $line = $this->withoutBom($line, $read);
                $read += strlen($line);
                $line = rtrim($line, "\r\n");
                if (trim($line) !== '') {
                    $lines[] = $line;
                }
            }
            $this->bytesRead += $read;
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
     * With $end, lines that start at or after that byte are not read.
     *
     * @return \Generator<int, array{timestamp:string, level:string, message:string, context:string, offset:int, env:string, raw:string, format:string}>
     */
    public function entries(string $filePath, int $start = 0, ?int $end = null): \Generator
    {
        $format = $this->formatFor($filePath);
        $name = $format->name();
        $fast = get_class($format) === LaravelFormat::class;

        $handle = @fopen($filePath, 'r');
        if (!$handle) {
            return;
        }

        $begin = max(0, $start);
        try {
            if ($start > 0) {
                fseek($handle, $start);
            }

            $current = null;
            while (true) {
                $offset = ftell($handle);
                if ($end !== null && $offset >= $end) {
                    break;
                }
                $line = fgets($handle);
                if ($line === false) {
                    break;
                }

                $line = rtrim($line, "\r\n");
                if ($offset === 0) {
                    $line = $this->withoutBom($line, 0);
                }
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
            $this->bytesRead += max(0, (int) ftell($handle) - $begin);
            fclose($handle);
        }
    }

    /**
     * Stream entries newest first, reading the file backwards from $end (default: its end) down to $start.
     *
     * @return \Generator<int, array{timestamp:string, level:string, message:string, context:string, offset:int, env:string, raw:string, format:string}>
     */
    public function entriesBackward(string $filePath, ?int $end = null, int $start = 0): \Generator
    {
        $format = $this->formatFor($filePath);
        $name = $format->name();
        $fast = get_class($format) === LaravelFormat::class;

        $handle = @fopen($filePath, 'r');
        if (!$handle) {
            return;
        }

        try {
            clearstatcache(true, $filePath);
            $pos = min($end ?? PHP_INT_MAX, (int) filesize($filePath));
            $carry = '';
            $context = []; // lines under the entry being read, newest first

            while ($pos > $start) {
                $read = min(self::CHUNK, $pos - $start);
                $pos -= $read;
                fseek($handle, $pos);
                $this->bytesRead += $read;
                $lines = explode("\n", fread($handle, $read) . $carry);

                // The first piece may be the end of a line that starts in the part before this one.
                $at = $pos;
                $carry = '';
                if ($pos > $start) {
                    $carry = array_shift($lines);
                    $at += strlen($carry) + 1;
                }

                $offsets = [];
                foreach ($lines as $i => $line) {
                    $offsets[$i] = $at;
                    $at += strlen($line) + 1;
                }

                for ($i = count($lines) - 1; $i >= 0; $i--) {
                    $line = rtrim($lines[$i], "\r");
                    if ($offsets[$i] === 0) {
                        $line = $this->withoutBom($line, 0);
                    }
                    if (trim($line) === '') {
                        continue;
                    }

                    $entry = null;
                    if ($fast) {
                        if ($line[0] === '[' && preg_match(self::HEADER_PATTERN, $line, $m)) {
                            $entry = [
                                'timestamp' => $m[1], 'level' => strtoupper($m[3]), 'message' => $m[4], 'context' => '',
                                'offset' => $offsets[$i], 'env' => $m[2], 'raw' => $line, 'format' => 'laravel',
                            ];
                        }
                    } elseif (($parts = $format->start($line)) !== null) {
                        $entry = $this->makeEntry($parts, $offsets[$i], $line, $name);
                    }

                    if ($entry === null) {
                        // Keep memory in check for files with very long blocks and no entry lines.
                        if (count($context) < 20000) {
                            $context[] = $line;
                        }
                        continue;
                    }

                    if ($context !== []) {
                        $entry['context'] .= implode("\n", array_reverse($context)) . "\n";
                        $context = [];
                    }

                    yield $entry;
                }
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
     * Bytes read from log files so far, for tests and speed checks.
     */
    public function bytesRead(): int
    {
        return $this->bytesRead;
    }

    /**
     * Lower PHP's limit for patterns while a search with one runs. A pattern that goes over it counts as
     * no match. Returns the old limit for restorePatternLimit(), or null when nothing was changed.
     *
     * @param array<string, mixed> $filters from normaliseFilters()
     */
    private function limitPatterns(array $filters): ?string
    {
        if ($filters['pattern'] === null) {
            return null;
        }

        $old = ini_set('pcre.backtrack_limit', (string) self::PATTERN_BACKTRACK_LIMIT);

        return $old === false ? null : $old;
    }

    private function restorePatternLimit(?string $old): void
    {
        if ($old !== null) {
            ini_set('pcre.backtrack_limit', $old);
        }
    }

    /**
     * @param array<string, mixed> $filters
     * @return array{entries: array<int, array<string, mixed>>, total:int, total_pages:int, current_page:int, stats: array<string, int>, groups: array<int, array<string, mixed>>, timeline: array<string, mixed>, error: ?string}
     */
    private function scan(string $filePath, array $filters, int $page, int $perPage, int $start = 0, ?int $end = null): array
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
        $limits = $this->limitPatterns($filters);

        try {
            foreach ($this->entries($filePath, $start) as $entry) {
                if ($end !== null && $entry['offset'] >= $end) {
                    break;
                }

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
        } finally {
            $this->restorePatternLimit($limits);
        }

        if ($start === 0 && $end === null) {
            $this->rememberStats($filePath, $stats);
        }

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
            // Asked for a page past the end: show the last (oldest) page, as 1.0 did. The window is then
            // bigger than the number of matches, so it holds all of them and nothing has to be read again.
            $page = $totalPages;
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
     * Files this big or bigger use the saved index. From config "index_after_mb".
     */
    private function indexAfter(): int
    {
        return (int) round(max(0.0, (float) config('loglens.index_after_mb', 20)) * 1048576);
    }

    /**
     * Reading a very big file from start to end can outlast PHP's time limit.
     */
    private function allowTime(): void
    {
        if (function_exists('set_time_limit')) {
            @set_time_limit(0);
        }
    }

    /**
     * Remove what is saved about a file. It holds messages from the log, so it should not outlive them.
     * Call this before the file is deleted.
     */
    public function forget(string $filePath): void
    {
        $store = app(IndexStore::class);
        foreach (array_keys($this->formats()) as $format) {
            $store->forget($this->indexKey($filePath, $format));
        }
        unset($this->formatMemo[$filePath]);
    }

    private function indexKey(string $filePath, string $format): string
    {
        return md5((realpath($filePath) ?: $filePath) . '|' . $format . '|' . self::INDEX_VERSION);
    }

    /**
     * The saved index of a file, brought up to date with the lines added since it was saved.
     *
     * Returns null when $complete is false and that would take long: no index yet, a lot was added, or
     * another request is building it right now.
     *
     * @return array<string, mixed>|null
     */
    private function index(string $filePath, bool $complete): ?array
    {
        $store = app(IndexStore::class);
        $key = $this->indexKey($filePath, $this->formatFor($filePath)->name());

        clearstatcache(true, $filePath);
        $size = (int) filesize($filePath);
        $end = $this->lastLineEnd($filePath, $size);

        $state = $this->usable($filePath, $size, $store->load($key));
        if ($state !== null && $state['pos'] >= $end) {
            return $state;
        }

        $missing = $end - ($state['pos'] ?? 0);
        if (!$complete && $missing > (int) config('loglens.quick_catch_up', self::QUICK_CATCH_UP)) {
            return null;
        }

        $lock = $store->lock($key, $complete);
        if ($lock === null && !$complete) {
            return null;
        }

        try {
            // Another request may have saved it while this one waited for the lock.
            $saved = $this->usable($filePath, $size, $store->load($key));
            if ($saved !== null && $saved['pos'] >= $end) {
                return $saved;
            }

            // Reading a very big file once can outlast PHP's time limit. Finish and save it even if the
            // page is closed, so the work is not lost.
            if ($complete && $end - ($saved['pos'] ?? 0) > $this->indexAfter()) {
                $this->allowTime();
                ignore_user_abort(true);
            }

            $state = $this->extendIndex($filePath, $saved ?? $this->blankIndex($filePath, $size), $end);
            $store->save($key, $state);

            return $state;
        } finally {
            $store->unlock($lock ?? false);
        }
    }

    /**
     * A loaded index, or null when it can't be used: old layout, or the file was emptied or replaced.
     *
     * @param array<string, mixed>|null $state
     * @return array<string, mixed>|null
     */
    private function usable(string $filePath, int $size, ?array $state): ?array
    {
        if ($state === null || ($state['v'] ?? 0) !== self::INDEX_VERSION || $state['pos'] > $size) {
            return null;
        }

        return $this->head($filePath, (int) $state['head_len']) === $state['head'] ? $state : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function blankIndex(string $filePath, int $size): array
    {
        $length = min(4096, $size);

        return [
            'v' => self::INDEX_VERSION,
            'pos' => 0,
            'head' => $this->head($filePath, $length),
            'head_len' => $length,
            'count' => 0,
            'levels' => [],
            'hours' => [],
            'marks' => ['*' => []],
            'groups' => [],
            'other_groups' => 0,
        ];
    }

    /**
     * A short fingerprint of the start of the file, to notice when it was replaced by another one.
     */
    private function head(string $filePath, int $length): string
    {
        $handle = @fopen($filePath, 'r');
        if (!$handle) {
            return '';
        }
        $bytes = $length > 0 ? (string) fread($handle, $length) : '';
        $this->bytesRead += strlen($bytes);
        fclose($handle);

        return md5($bytes);
    }

    /**
     * Where the last full line of the file ends. A line still being written is left for later.
     */
    private function lastLineEnd(string $filePath, int $size): int
    {
        $handle = @fopen($filePath, 'r');
        if (!$handle) {
            return 0;
        }

        try {
            $pos = $size;
            while ($pos > 0) {
                $read = min(65536, $pos);
                $pos -= $read;
                fseek($handle, $pos);
                $this->bytesRead += $read;
                $cut = strrpos((string) fread($handle, $read), "\n");
                if ($cut !== false) {
                    return $pos + $cut + 1;
                }
            }

            return 0;
        } finally {
            fclose($handle);
        }
    }

    /**
     * Read the entry lines between the index's position and $end, and add them to the index.
     *
     * @param array<string, mixed> $state
     * @return array<string, mixed>
     */
    private function extendIndex(string $filePath, array $state, int $end): array
    {
        $format = $this->formatFor($filePath);
        $fast = get_class($format) === LaravelFormat::class;
        $every = self::MARK_EVERY;

        $handle = @fopen($filePath, 'r');
        if (!$handle) {
            return $state;
        }

        try {
            fseek($handle, (int) $state['pos']);
            while (($offset = (int) ftell($handle)) < $end && ($line = fgets($handle)) !== false) {
                $line = rtrim($line, "\r\n");
                if ($offset === 0) {
                    $line = $this->withoutBom($line, 0);
                }
                if ($line === '' || trim($line) === '') {
                    continue;
                }

                if ($fast) {
                    if ($line[0] !== '[' || !preg_match(self::HEADER_PATTERN, $line, $m)) {
                        continue;
                    }
                    [$timestamp, $level, $message] = [$m[1], strtolower($m[3]), $m[4]];
                } else {
                    $parts = $format->start($line);
                    if ($parts === null) {
                        continue;
                    }
                    [$timestamp, $level, $message] = [$parts['timestamp'], strtolower($parts['level']), $parts['message']];
                }

                if ($state['count'] % $every === 0) {
                    $state['marks']['*'][] = $offset;
                }
                $state['count']++;

                $seen = $state['levels'][$level] ?? 0;
                if ($seen % $every === 0) {
                    $state['marks'][$level][] = $offset;
                }
                $state['levels'][$level] = $seen + 1;

                $hour = substr($this->normalTime($timestamp), 0, 13);
                if (!isset($state['hours'][$hour])) {
                    $state['hours'][$hour] = ['first' => $offset, 'n' => []];
                }
                $state['hours'][$hour]['n'][$level] = ($state['hours'][$hour]['n'][$level] ?? 0) + 1;

                $entry = ['level' => strtoupper($level), 'message' => $message];
                $hash = $this->groupHash($entry);
                if (isset($state['groups'][$hash])) {
                    $group = &$state['groups'][$hash];
                    $group['count']++;
                    $group['last'] = $timestamp;
                    $group['last_offset'] = $offset;
                    unset($group);
                } elseif (count($state['groups']) < self::MAX_GROUPS) {
                    $state['groups'][$hash] = [
                        'hash' => $hash,
                        'level' => $level,
                        'message' => mb_substr($this->messageOnly($message), 0, 300),
                        'count' => 1,
                        'first' => $timestamp,
                        'last' => $timestamp,
                        'first_offset' => $offset,
                        'last_offset' => $offset,
                    ];
                } else {
                    $state['other_groups']++;
                }
            }
        } finally {
            $this->bytesRead += max(0, (int) ftell($handle) - (int) $state['pos']);
            fclose($handle);
        }

        $state['pos'] = $end;

        return $state;
    }

    /**
     * @param array<string, mixed> $index
     * @return array<string, int>
     */
    private function statsOf(array $index): array
    {
        $stats = $this->blankStats();
        foreach ($stats as $level => $count) {
            $stats[$level] = (int) ($index['levels'][$level] ?? 0);
        }

        return $stats;
    }

    /**
     * Hourly counts for the timeline, for the picked levels (none picked means all).
     *
     * @param array<string, mixed> $index
     * @param array<string, bool> $levels
     * @return array<string, array{total:int, error:int, warning:int}>
     */
    private function hoursOf(array $index, array $levels): array
    {
        $hours = [];
        foreach ($index['hours'] as $hour => $data) {
            $counts = ['total' => 0, 'error' => 0, 'warning' => 0];
            foreach ($data['n'] as $level => $n) {
                if (!$this->hasLevel($levels, $level)) {
                    continue;
                }
                $counts['total'] += $n;
                if (isset(self::SEVERE[$level])) {
                    $counts['error'] += $n;
                } elseif ($level === 'warning') {
                    $counts['warning'] += $n;
                }
            }
            if ($counts['total'] > 0) {
                $hours[$hour] = $counts;
            }
        }

        return $hours;
    }

    /**
     * The part of the file written in the hours of a time filter: [start, end], or [null, null] when none.
     *
     * @param array<string, mixed> $index
     * @param array<string, mixed> $f
     * @return array{0: ?int, 1: ?int}
     */
    private function window(array $index, array $f): array
    {
        $lows = array_filter([$f['from'], $f['date'] !== '' ? $f['date'] . ' 00:00:00' : '']);
        $highs = array_filter([$f['to'], $f['date'] !== '' ? $f['date'] . ' 23:59:59' : '']);
        $low = $lows !== [] ? substr(max($lows), 0, 13) : '';
        $high = $highs !== [] ? substr(min($highs), 0, 13) : '';

        $start = null;
        foreach ($index['hours'] as $hour => $data) {
            $hour = (string) $hour;
            if (($low === '' || strcmp($hour, $low) >= 0) && ($high === '' || strcmp($hour, $high) <= 0)) {
                $start = $start === null ? $data['first'] : min($start, $data['first']);
            }
        }
        if ($start === null) {
            return [null, null];
        }

        // Logs are written in time order, so the range ends where the first later hour starts.
        $end = (int) $index['pos'];
        if ($high !== '') {
            foreach ($index['hours'] as $hour => $data) {
                if (strcmp((string) $hour, $high) > 0 && $data['first'] > $start) {
                    $end = min($end, (int) $data['first']);
                }
            }
        }

        return [(int) $start, $end];
    }

    /**
     * The groups for the grouped view, for the picked levels (none picked means all), most common first.
     *
     * @param array<string, mixed> $index
     * @param array<string, bool> $levels
     * @return array{groups: array<int, array<string, mixed>>, group_count: int, other_groups: int}
     */
    private function groupList(array $index, array $levels): array
    {
        $groups = [];
        foreach ($index['groups'] as $group) {
            if ($this->hasLevel($levels, $group['level'])) {
                $groups[] = $group;
            }
        }
        usort($groups, fn ($a, $b) => [$b['count'], $b['last']] <=> [$a['count'], $a['last']]);

        return [
            'groups' => array_slice($groups, 0, 100),
            'group_count' => count($groups),
            'other_groups' => $levels === [] ? (int) $index['other_groups'] : 0,
        ];
    }

    /**
     * One page of entries for all levels ("*") or one, using the saved places of every 256th entry.
     *
     * @param array<string, mixed> $index
     * @return array<int, array<string, mixed>>
     */
    private function readByMarks(string $filePath, array $index, string $levelKey, int $page, int $perPage, int $total): array
    {
        // Counting from the oldest entry, this page holds entries $from to $to.
        $to = $total - 1 - ($page - 1) * $perPage;
        $from = max(0, $to - $perPage + 1);
        $mark = intdiv($from, self::MARK_EVERY);
        $offset = $index['marks'][$levelKey][$mark] ?? null;
        if ($offset === null) {
            return [];
        }

        $n = $mark * self::MARK_EVERY;
        $entries = [];
        foreach ($this->entries($filePath, (int) $offset) as $entry) {
            if ($levelKey !== '*' && strtolower($entry['level']) !== $levelKey) {
                continue;
            }
            if ($n >= $from) {
                $entries[] = $this->enrich($entry);
            }
            if (++$n > $to) {
                break;
            }
        }

        return array_reverse($entries);
    }

    /**
     * Read one page from the end of the file (or of the part from $start to $end), without counting
     * everything. Returns the entries and whether older ones exist.
     *
     * @param array<string, mixed> $f
     * @return array{entries: array<int, array<string, mixed>>, has_older: bool}
     */
    private function fromEnd(string $filePath, array $f, int $page, int $perPage, int $start = 0, ?int $end = null): array
    {
        $skip = ($page - 1) * $perPage;
        $lows = array_filter([$f['from'], $f['date'] !== '' ? $f['date'] . ' 00:00:00' : '']);
        $floor = $lows !== [] ? max($lows) : '';
        $entries = [];
        $older = false;
        $limits = $this->limitPatterns($f);

        try {
            foreach ($this->entriesBackward($filePath, $end, $start) as $entry) {
                // Logs are written in time order: past the start of the range, nothing older can match.
                if ($floor !== '' && strcmp($this->normalTime($entry['timestamp']), $floor) < 0) {
                    break;
                }
                if (!$this->matchesBase($entry, $f) || !$this->matchesTime($entry, $f)
                    || ($f['group'] !== '' && $this->groupHash($entry) !== $f['group'])) {
                    continue;
                }
                if ($skip > 0) {
                    $skip--;
                    continue;
                }
                if (count($entries) === $perPage) {
                    $older = true;
                    break;
                }
                $entries[] = $this->enrich($entry);
            }
        } finally {
            $this->restorePatternLimit($limits);
        }

        return ['entries' => $entries, 'has_older' => $older];
    }

    /**
     * A page read from the end before the counts are known.
     *
     * @param array<string, mixed> $f
     * @param array<string, mixed>|null $index
     * @return array<string, mixed>
     */
    private function quick(string $filePath, array $f, int $page, int $perPage, ?array $index, int $start = 0, ?int $end = null): array
    {
        $found = $this->fromEnd($filePath, $f, $page, $perPage, $start, $end);
        $searching = $this->isSearch($f);

        return array_merge($this->emptyResult(), [
            'entries' => $found['entries'],
            'total' => null,
            'total_pages' => null,
            'current_page' => $page,
            'stats' => $index !== null ? $this->statsOf($index) : null,
            'timeline' => ($index !== null && !$searching) ? $this->timeline($this->hoursOf($index, $f['levels'])) : null,
            'error' => $f['regex_error'],
            'ready' => false,
            'has_older' => $found['has_older'],
        ]);
    }

    /**
     * Where the entry that starts at $offset ends: the start of the next entry, or the end of the file.
     */
    private function entryEnd(string $filePath, int $offset): int
    {
        $format = $this->formatFor($filePath);
        $handle = @fopen($filePath, 'r');
        if (!$handle) {
            return $offset;
        }

        try {
            fseek($handle, $offset);
            fgets($handle);
            while (true) {
                $at = (int) ftell($handle);
                $line = fgets($handle);
                if ($line === false) {
                    return $at;
                }
                $line = rtrim($line, "\r\n");
                if (trim($line) !== '' && $format->start($line) !== null) {
                    return $at;
                }
            }
        } finally {
            fclose($handle);
        }
    }

    /**
     * @param array<int, array<string, mixed>> $entries
     * @return array{entries: array<int, array<string, mixed>>, total: int, total_pages: int, current_page: int}
     */
    private function result(array $entries, int $total, int $page, int $perPage): array
    {
        return [
            'entries' => $entries,
            'total' => $total,
            'total_pages' => max(1, (int) ceil($total / $perPage)),
            'current_page' => $page,
        ];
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

        // Counted in UTC, whatever the app's time zone is: there every day has 24 hours, so bars line up
        // on days when the clock changes. Entries without a real date are left out.
        $times = [];
        foreach ($hours as $hour => $counts) {
            $time = preg_match('/^\d{4}-\d{2}-\d{2} \d{2}$/', (string) $hour) ? strtotime($hour . ':00:00 UTC') : false;
            if ($time !== false) {
                $times[$time] = $counts;
            }
        }
        if ($times === []) {
            return ['unit' => 'hour', 'buckets' => [], 'max' => 0];
        }

        ksort($times);
        $first = (int) array_key_first($times);
        $last = (int) array_key_last($times);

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
                'hour' => $t - self::over($t, 3600),
                '6 hours' => $t - self::over($t, 6 * 3600),
                'day' => $t - self::over($t, 86400),
                default => (int) gmmktime(0, 0, 0, (int) gmdate('n', $t), 1, (int) gmdate('Y', $t)),
            };
        };
        $nextOf = static function (int $t) use ($unit): int {
            return match ($unit) {
                'hour' => $t + 3600,
                '6 hours' => $t + 6 * 3600,
                'day' => $t + 86400,
                default => (int) gmmktime(0, 0, 0, (int) gmdate('n', $t) + 1, 1, (int) gmdate('Y', $t)),
            };
        };

        $merged = [];
        foreach ($times as $time => $counts) {
            $key = $startOf($time);
            $merged[$key] = $merged[$key] ?? ['total' => 0, 'error' => 0, 'warning' => 0];
            foreach ($counts as $name => $value) {
                $merged[$key][$name] += $value;
            }
        }

        $buckets = [];
        for ($t = $startOf($first); $t <= $last; $t = $nextOf($t)) {
            $next = $nextOf($t);
            $counts = $merged[$t] ?? ['total' => 0, 'error' => 0, 'warning' => 0];
            $buckets[] = $counts + [
                'from' => gmdate('Y-m-d\TH:i', $t),
                'to' => gmdate('Y-m-d\TH:i', $next - 60),
                'label' => match ($unit) {
                    'hour', '6 hours' => gmdate('M j, H:00', $t),
                    'day' => gmdate('D, M j', $t),
                    default => gmdate('F Y', $t),
                },
            ];
        }

        // Keep the newest 120 bars at most.
        $buckets = array_slice($buckets, -120);

        return ['unit' => $unit, 'buckets' => $buckets, 'max' => max(array_column($buckets, 'total'))];
    }

    /**
     * What is left over after dividing, never below zero, so times before 1970 work too.
     */
    private static function over(int $time, int $step): int
    {
        return (($time % $step) + $step) % $step;
    }

    private function withoutBom(string $line, int $offset): string
    {
        return $offset === 0 && str_starts_with($line, self::BOM) ? substr($line, 3) : $line;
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

        $line = $this->withoutBom(rtrim($line, "\r\n"), $offset);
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
     * True when only reading every entry can tell how many match, because the index has no count for it.
     *
     * @param array<string, mixed> $f
     */
    private function isSearch(array $f): bool
    {
        return $f['pattern'] !== null || $f['include'] !== [] || $f['exclude'] !== [] || $f['hide'] !== [];
    }

    /**
     * @param array<string, bool> $levels the picked levels; none picked means all
     */
    private function hasLevel(array $levels, string $level): bool
    {
        return $levels === [] || isset($levels[$level]);
    }

    /**
     * Everything the search, level and hide filters look at. The time and group filters are separate so the
     * timeline and grouped view can show what the other filters let through.
     *
     * @param array<string, mixed> $entry
     * @param array<string, mixed> $filters
     */
    private function matchesBase(array $entry, array $filters): bool
    {
        if (!$this->hasLevel($filters['levels'], strtolower($entry['level']))) {
            return false;
        }

        if ($filters['hide'] !== [] && isset($filters['hide'][$this->groupHash($entry)])) {
            return false;
        }

        if ($filters['pattern'] === null && $filters['include'] === [] && $filters['exclude'] === []) {
            return true;
        }

        $haystack = $entry['message'] . "\n" . $entry['context'];

        if ($filters['pattern'] !== null) {
            $found = @preg_match($filters['pattern'], $haystack);
            if ($found === false && preg_last_error() === PREG_BAD_UTF8_ERROR) {
                // Patterns only work on valid text, so swap broken bytes for "?" and look again.
                $found = @preg_match($filters['pattern'], mb_scrub($haystack, 'UTF-8'));
            }

            return $found === 1;
        }

        foreach ($filters['include'] as $term) {
            if (!self::contains($haystack, $term)) {
                return false;
            }
        }

        foreach ($filters['exclude'] as $term) {
            if (self::contains($haystack, $term)) {
                return false;
            }
        }

        return true;
    }

    /**
     * True when the text has the word, in capitals or not. stripos() only knows A to Z, so words with other
     * letters take the slower way.
     */
    private static function contains(string $text, string $word): bool
    {
        if (preg_match('/[^\x00-\x7F]/', $word) !== 1) {
            return stripos($text, $word) !== false;
        }

        return str_contains($text, $word) || mb_stripos($text, $word, 0, 'UTF-8') !== false;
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

        $levels = self::listOf(strtolower((string) ($filters['level'] ?? '')));

        return [
            'levels' => isset($levels['all']) ? [] : $levels,
            'hide' => self::listOf((string) ($filters['hide'] ?? '')),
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
     * "error, critical" -> ['error' => true, 'critical' => true]
     *
     * @return array<string, bool>
     */
    private static function listOf(string $value): array
    {
        return array_fill_keys(array_filter(array_map('trim', explode(',', $value)), fn ($part) => $part !== ''), true);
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
