<?php

namespace Laxmidhar\LogLens\Services;

use Illuminate\Support\Facades\File;

class LogParser
{
    /**
     * Parse logs with pagination and optional filters without loading the whole file into memory.
     *
     * @param array{level?:string,search?:string,date?:string} $filters
     * @return array{entries: array<int, array<string, string>>, total:int, total_pages:int, current_page:int}
     */
    public function parse(string $filePath, array $filters, int $page, int $perPage): array
    {
        if (!File::exists($filePath) || File::size($filePath) === 0) {
            return ['entries' => [], 'total' => 0, 'total_pages' => 1, 'current_page' => 1];
        }

        $page = max(1, $page);
        $perPage = max(1, $perPage);

        $total = 0;
        foreach ($this->entryGenerator($filePath) as $entry) {
            if ($this->matchesFilters($entry, $filters)) {
                $total++;
            }
        }

        $totalPages = max(1, (int) ceil($total / $perPage));
        $page = min($page, $totalPages);
        $offset = ($page - 1) * $perPage;

        if ($total === 0) {
            return ['entries' => [], 'total' => 0, 'total_pages' => 1, 'current_page' => 1];
        }

        $forwardStart = max(0, $total - $offset - $perPage);
        $forwardEnd = $total - $offset - 1;

        $entries = [];
        $forwardMatchIndex = 0;
        foreach ($this->entryGenerator($filePath) as $entry) {
            if (!$this->matchesFilters($entry, $filters)) {
                continue;
            }

            if ($forwardMatchIndex >= $forwardStart && $forwardMatchIndex <= $forwardEnd) {
                $entries[] = $entry;
            }

            if ($forwardMatchIndex > $forwardEnd) {
                break;
            }

            $forwardMatchIndex++;
        }

        return [
            'entries' => array_reverse($entries),
            'total' => $total,
            'total_pages' => $totalPages,
            'current_page' => $page,
        ];
    }

    /**
     * @return array{error:int, warning:int, info:int, debug:int}
     */
    public function stats(string $filePath): array
    {
        $stats = ['error' => 0, 'warning' => 0, 'info' => 0, 'debug' => 0];

        if (!File::exists($filePath) || File::size($filePath) === 0) {
            return $stats;
        }

        foreach ($this->entryGenerator($filePath) as $entry) {
            $level = strtolower($entry['level']);
            if (isset($stats[$level])) {
                $stats[$level]++;
            }
        }

        return $stats;
    }

    /**
     * @return \Generator<int, array{timestamp:string, level:string, message:string, context:string}>
     */
    private function entryGenerator(string $filePath): \Generator
    {
        $pattern = '/^\[(\d{4}-\d{2}-\d{2}\s+\d{2}:\d{2}:\d{2})\](?:\s+\w+\.)?(\w+):\s+(.+)$/';
        $handle = fopen($filePath, 'r');
        if (!$handle) {
            return;
        }

        try {
            $current = null;
            while (!feof($handle)) {
                $line = fgets($handle);
                if ($line === false) {
                    continue;
                }

                $line = trim($line);
                if ($line === '') {
                    continue;
                }

                if (preg_match($pattern, $line, $matches)) {
                    if ($current !== null) {
                        yield $current;
                    }

                    $current = [
                        'timestamp' => $matches[1],
                        'level' => strtoupper($matches[2]),
                        'message' => $matches[3],
                        'context' => '',
                    ];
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
     * @param array{timestamp:string, level:string, message:string, context:string} $entry
     * @param array{level?:string,search?:string,date?:string} $filters
     */
    private function matchesFilters(array $entry, array $filters): bool
    {
        $level = strtolower((string) ($filters['level'] ?? 'all'));
        $search = strtolower(trim((string) ($filters['search'] ?? '')));
        $date = trim((string) ($filters['date'] ?? ''));

        if ($level !== '' && $level !== 'all' && strtolower($entry['level']) !== $level) {
            return false;
        }

        if ($date !== '' && !str_starts_with($entry['timestamp'], $date)) {
            return false;
        }

        if ($search !== '') {
            $haystack = strtolower($entry['message'] . "\n" . $entry['context']);
            if (!str_contains($haystack, $search)) {
                return false;
            }
        }

        return true;
    }
}
