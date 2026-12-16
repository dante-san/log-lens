<?php

namespace Laxmidhar\LogLens\Formats;

use Laxmidhar\LogLens\Services\LogParser;

/**
 * Laravel's default log files (Monolog's LineFormatter):
 * [2026-02-23 11:07:15] local.ERROR: Something broke {"exception":"[object] (RuntimeException(code: 0): ..."}
 */
class LaravelFormat extends AbstractFormat
{
    public function name(): string
    {
        return 'laravel';
    }

    public function label(): string
    {
        return 'Laravel';
    }

    public function start(string $line): ?array
    {
        if ($line === '' || $line[0] !== '[' || !preg_match(LogParser::HEADER_PATTERN, $line, $m)) {
            return null;
        }

        return ['timestamp' => $m[1], 'level' => $m[3], 'message' => $m[4], 'env' => $m[2]];
    }

    public function enrich(array $entry, LogParser $parser): array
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
        $entry['frames'] = $parser->frames($entry['trace']);
        $extra = $entry['context_json'];
        if (is_array($extra) && is_string($exception)) {
            unset($extra['exception']);
        }
        $entry['extra'] = is_array($extra) && $extra !== [] ? $extra : null;

        return $entry;
    }

    public function toText(array $entry): string
    {
        if (isset($entry['raw'])) {
            return $entry['raw'] . "\n" . $entry['context'];
        }

        $env = ($entry['env'] ?? '') !== '' ? $entry['env'] . '.' : '';

        return '[' . $entry['timestamp'] . '] ' . $env . $entry['level'] . ': ' . $entry['message'] . "\n" . $entry['context'];
    }
}
