<?php

namespace Laxmidhar\LogLens\Formats;

/**
 * Web server access logs in the "combined" or "common" format, used by Nginx and Apache:
 * 203.0.113.9 - - [23/Feb/2026:11:07:15 +0000] "GET /users/42 HTTP/1.1" 404 153 "-" "Mozilla/5.0"
 *
 * 5xx answers count as errors, 4xx as warnings, the rest as info.
 */
class AccessLogFormat extends AbstractFormat
{
    private const PATTERN = '~^(\S+) (\S+) (\S+) \[(\d{2})/(\w{3})/(\d{4}):(\d{2}:\d{2}:\d{2}) ([+-]\d{2})(\d{2})\] "((?:[^"\\\\]|\\\\.)*)" (\d{3}) (\S+)(?: "((?:[^"\\\\]|\\\\.)*)" "((?:[^"\\\\]|\\\\.)*)")?~';

    public function name(): string
    {
        return 'access';
    }

    public function label(): string
    {
        return 'Access log';
    }

    public function start(string $line): ?array
    {
        if (!preg_match(self::PATTERN, $line, $m)) {
            return null;
        }

        $status = (int) $m[11];
        $request = preg_replace('/ HTTP\/[\d.]+$/', '', $m[10]);

        return [
            'timestamp' => $m[6] . '-' . $this->month($m[5]) . '-' . $m[4] . 'T' . $m[7] . $m[8] . ':' . $m[9],
            'level' => $status >= 500 ? 'error' : ($status >= 400 ? 'warning' : 'info'),
            'message' => ($request === '' || $request === '-' ? $m[10] : $request) . ' ' . $status,
            'env' => '',
        ];
    }

    protected function extra(array $entry): ?array
    {
        if (!preg_match(self::PATTERN, (string) ($entry['raw'] ?? ''), $m)) {
            return null;
        }

        return array_filter([
            'client' => $m[1],
            'user' => $m[3] !== '-' ? $m[3] : null,
            'request' => $m[10],
            'status' => (int) $m[11],
            'bytes' => ctype_digit($m[12]) ? (int) $m[12] : null,
            'referrer' => isset($m[13]) && $m[13] !== '-' && $m[13] !== '' ? stripcslashes($m[13]) : null,
            'user_agent' => isset($m[14]) && $m[14] !== '-' && $m[14] !== '' ? stripcslashes($m[14]) : null,
        ], fn ($value) => $value !== null);
    }
}
