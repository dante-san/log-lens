<?php

namespace Laxmidhar\LogLens\Formats;

/**
 * Apache error logs (2.4 style):
 * [Mon Feb 23 11:07:15.123456 2026] [core:error] [pid 1234:tid 5678] [client 203.0.113.9:51234] AH00124: Request exceeded the limit
 */
class ApacheErrorFormat extends AbstractFormat
{
    private const PATTERN = '~^\[\w{3} (\w{3}) +(\d{1,2}) (\d{2}:\d{2}:\d{2})(?:\.\d+)? (\d{4})\] \[(?:([\w-]+):)?(\w+)\](?: \[pid ([^\]]*)\])?(?: \[client ([^\]]*)\])? ?(.*)$~';

    public function name(): string
    {
        return 'apache-error';
    }

    public function label(): string
    {
        return 'Apache error log';
    }

    public function start(string $line): ?array
    {
        if ($line === '' || $line[0] !== '[' || !preg_match(self::PATTERN, $line, $m)) {
            return null;
        }

        return [
            'timestamp' => $m[4] . '-' . $this->month($m[1]) . '-' . str_pad($m[2], 2, '0', STR_PAD_LEFT) . ' ' . $m[3],
            'level' => $this->level($m[6], 'error'),
            'message' => $m[9],
            'env' => $m[5],
        ];
    }

    protected function extra(array $entry): ?array
    {
        if (!preg_match(self::PATTERN, (string) ($entry['raw'] ?? ''), $m)) {
            return null;
        }

        return array_filter([
            'module' => $m[5] !== '' ? $m[5] : null,
            'process' => ($m[7] ?? '') !== '' ? $m[7] : null,
            'client' => ($m[8] ?? '') !== '' ? $m[8] : null,
        ], fn ($value) => $value !== null);
    }
}
