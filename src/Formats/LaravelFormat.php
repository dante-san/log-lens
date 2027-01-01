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

        // Monolog writes "message {json}" with the JSON possibly running over several lines. The message
        // can have several lines too, as with SQL errors, so look for the JSON in the lines below as well.
        $whole = $message . ($context !== '' ? "\n" . $context : '');
        $more = null;
        $start = strpos($whole, ' {');
        for ($tries = 0; $start !== false && $tries < 5; $tries++) {
            $found = $this->trailingJson(substr($whole, $start + 1));
            if ($found !== null) {
                [$entry['context_json'], $more] = $found;
                $entry['text'] = rtrim(substr($whole, 0, $start));
                break;
            }
            $start = strpos($whole, $start < strlen($message) ? ' {' : ' {"', $start + 2);
        }
        // Monolog outside Laravel writes "[]" for values that are empty.
        $entry['text'] = preg_replace('/(?: \[\]){1,2}$/', '', $entry['text']) ?? $entry['text'];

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
        $entry['trace'] = is_string($exception) ? rtrim($exception) : ($entry['context_json'] === null ? $context : '');
        $entry['frames'] = $parser->frames($entry['trace']);
        $extra = $entry['context_json'];
        if (is_array($extra) && is_string($exception)) {
            unset($extra['exception']);
        }
        if ($more !== null) {
            $extra = (is_array($extra) ? $extra : []) + ['extra' => $more];
        }
        $entry['extra'] = is_array($extra) && $extra !== [] ? $extra : null;

        return $entry;
    }

    /**
     * The JSON at the end of an entry: [context, extra]. Laravel adds a second part, the extra, for values
     * from its Context feature: 'message {"exception":"..."} {"trace_id":"..."}'.
     *
     * @return array{0: array<mixed>, 1: array<mixed>|null}|null null when the text is not JSON
     */
    private function trailingJson(string $text): ?array
    {
        $text = str_replace(["\r\n", "\n"], '\n', $text);
        $text = preg_replace('/(?:\s|\\\\n)*(?: \[\])?$/', '', $text) ?? $text;

        $all = json_decode($text, true, 512, JSON_INVALID_UTF8_SUBSTITUTE);
        if (is_array($all)) {
            return [$all, null];
        }

        $cut = strlen($text);
        for ($tries = 0; $tries < 5 && $cut > 0; $tries++) {
            $cut = strrpos(substr($text, 0, $cut), '} {"');
            if ($cut === false) {
                return null;
            }
            $extra = json_decode(substr($text, $cut + 2), true, 512, JSON_INVALID_UTF8_SUBSTITUTE);
            $context = is_array($extra) ? json_decode(substr($text, 0, $cut + 1), true, 512, JSON_INVALID_UTF8_SUBSTITUTE) : null;
            if (is_array($context)) {
                return [$context, $extra];
            }
        }

        return null;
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
