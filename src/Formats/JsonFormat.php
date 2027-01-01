<?php

namespace Laxmidhar\LogLens\Formats;

use Laxmidhar\LogLens\Services\LogParser;

/**
 * One JSON object per line: Monolog's JsonFormatter, and most other JSON loggers.
 * {"message":"Order failed","context":{...},"level":400,"level_name":"ERROR","channel":"local","datetime":"2026-02-23T11:07:15.123456+00:00","extra":{}}
 */
class JsonFormat extends AbstractFormat
{
    private const NUMBERS = [
        100 => 'debug', 200 => 'info', 250 => 'notice', 300 => 'warning',
        400 => 'error', 500 => 'critical', 550 => 'alert', 600 => 'emergency',
    ];

    /** Levels of pino and bunyan, the common JSON loggers of Node. */
    private const NODE_NUMBERS = [10 => 'debug', 20 => 'debug', 30 => 'info', 40 => 'warning', 50 => 'error', 60 => 'critical'];

    private const KNOWN = [
        'message', 'msg', 'level', 'level_name', 'levelname', 'severity', 'datetime', '@timestamp', 'timestamp',
        'time', 'ts', 'channel', 'context', 'extra',
    ];

    public function name(): string
    {
        return 'json';
    }

    public function label(): string
    {
        return 'JSON';
    }

    public function start(string $line): ?array
    {
        if ($line === '' || $line[0] !== '{') {
            return null;
        }

        $data = json_decode($line, true, 512, JSON_INVALID_UTF8_SUBSTITUTE);
        if (!is_array($data)) {
            return null;
        }

        $message = $data['message'] ?? $data['msg'] ?? null;
        if ($message === null && !isset($data['level']) && !isset($data['level_name'])) {
            return null;
        }

        return [
            'timestamp' => $this->time($data['datetime'] ?? $data['@timestamp'] ?? $data['timestamp'] ?? $data['time'] ?? $data['ts'] ?? ''),
            'level' => $this->levelFrom($data),
            'message' => $this->text($message),
            'env' => is_string($data['channel'] ?? null) ? $data['channel'] : '',
            // The whole line, so search looks at every field.
            'context' => $line . "\n",
        ];
    }

    public function enrich(array $entry, LogParser $parser): array
    {
        $data = json_decode((string) ($entry['raw'] ?? ''), true, 512, JSON_INVALID_UTF8_SUBSTITUTE);
        $data = is_array($data) ? $data : [];

        $context = is_array($data['context'] ?? null) ? $data['context'] : [];
        $exception = $context['exception'] ?? $data['exception'] ?? null;
        unset($context['exception']);

        $extra = $context;
        if (!empty($data['extra']) && is_array($data['extra'])) {
            $extra['extra'] = $data['extra'];
        }
        foreach ($data as $key => $value) {
            if (!in_array($key, self::KNOWN, true) && $key !== 'exception') {
                $extra[$key] = $value;
            }
        }

        $entry['text'] = $entry['message'];
        $entry['context_json'] = $data['context'] ?? null;
        $entry['exception'] = null;
        $entry['trace'] = '';
        $entry['frames'] = [];

        if (is_array($exception)) {
            [$file, $line] = $this->fileAndLine($this->text($exception['file'] ?? ''));
            $entry['exception'] = [
                'class' => $this->text($exception['class'] ?? 'Exception'),
                'code' => is_numeric($exception['code'] ?? null) ? (int) $exception['code'] : 0,
                'message' => $this->text($exception['message'] ?? ''),
                'file' => $file,
                'line' => $line,
            ];

            $trace = is_array($exception['trace'] ?? null) ? $exception['trace'] : [];
            $lines = [];
            foreach (array_values($trace) as $i => $step) {
                if (!is_string($step)) {
                    continue;
                }
                [$stepFile, $stepLine] = $this->fileAndLine($step);
                $lines[] = '#' . $i . ' ' . $step;
                $entry['frames'][] = [
                    'number' => $i,
                    'file' => $stepFile,
                    'line' => $stepLine,
                    'call' => '',
                    'vendor' => str_contains(str_replace('\\', '/', $stepFile), '/vendor/'),
                ];
            }
            $entry['trace'] = implode("\n", $lines);
        } elseif (is_string($exception)) {
            // Laravel's own "[object] (Class(code: 0): message at file:line)" text inside JSON.
            if (preg_match('/^\[object\] \(([^\s(]+)\(code: (-?\d+)\): (.*) at (.+?):(\d+)\)/s', $exception, $m)) {
                $entry['exception'] = [
                    'class' => $m[1], 'code' => (int) $m[2], 'message' => $m[3], 'file' => $m[4], 'line' => (int) $m[5],
                ];
            }
            $entry['trace'] = rtrim($exception);
            $entry['frames'] = $parser->frames($entry['trace']);
        }

        $entry['extra'] = $extra === [] ? null : $extra;

        return $entry;
    }

    public function toText(array $entry): string
    {
        return ($entry['raw'] ?? '') . "\n";
    }

    /**
     * @param array<string, mixed> $data
     */
    private function levelFrom(array $data): string
    {
        $value = $data['level_name'] ?? $data['levelname'] ?? $data['level'] ?? $data['severity'] ?? 'info';

        if (is_int($value) || is_float($value) || (is_string($value) && ctype_digit($value))) {
            $number = max(0, (int) $value);
            // Monolog numbers, or syslog numbers 0-7.
            if ($number <= 7) {
                return ['emergency', 'alert', 'critical', 'error', 'warning', 'notice', 'info', 'debug'][$number];
            }
            foreach (array_reverse($number < 100 ? self::NODE_NUMBERS : self::NUMBERS, true) as $min => $name) {
                if ($number >= $min) {
                    return $name;
                }
            }

            return 'debug';
        }

        return is_string($value) ? $this->level($value) : 'info';
    }

    /**
     * A JSON time value as text that starts with "Y-m-d H:i:s".
     */
    private function time($value): string
    {
        if (is_numeric($value)) {
            $seconds = (float) $value;
            // Thousandths of a second, or even smaller parts.
            for ($i = 0; $i < 3 && $seconds > 1e11; $i++) {
                $seconds /= 1000;
            }

            return abs($seconds) <= 1e11 ? date('Y-m-d\TH:i:sP', (int) $seconds) : '';
        }

        // Monolog 1 wrote {"date":"2026-02-20 10:00:00.000000","timezone":"UTC"}.
        if (is_array($value)) {
            $value = $value['date'] ?? '';
        }

        return is_string($value) ? $value : '';
    }

    private function text(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : (string) json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * "/app/Foo.php:12" -> ["/app/Foo.php", 12].
     *
     * @return array{0: string, 1: int}
     */
    private function fileAndLine(string $value): array
    {
        if (preg_match('/^(.*):(\d+)$/', $value, $m)) {
            return [$m[1], (int) $m[2]];
        }

        return [$value, 0];
    }
}
