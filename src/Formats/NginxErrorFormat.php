<?php

namespace Laxmidhar\LogLens\Formats;

/**
 * Nginx error logs:
 * 2026/02/23 11:07:15 [error] 1234#1234: *9 connect() failed (111: Connection refused), client: 203.0.113.9, server: example.com, request: "GET / HTTP/1.1"
 */
class NginxErrorFormat extends AbstractFormat
{
    private const PATTERN = '~^(\d{4})/(\d{2})/(\d{2}) (\d{2}:\d{2}:\d{2}) \[(\w+)\] (\d+)#(\d+): (?:\*(\d+) )?(.*)$~';

    private const DETAILS = '~, (client|server|request|upstream|host|referrer|subrequest): ("[^"]*"|[^,]*)~';

    public function name(): string
    {
        return 'nginx-error';
    }

    public function label(): string
    {
        return 'Nginx error log';
    }

    public function start(string $line): ?array
    {
        if ($line === '' || !ctype_digit($line[0]) || !preg_match(self::PATTERN, $line, $m)) {
            return null;
        }

        return [
            'timestamp' => $m[1] . '-' . $m[2] . '-' . $m[3] . ' ' . $m[4],
            'level' => $this->level($m[5], 'error'),
            'message' => $m[9],
            'env' => '',
        ];
    }

    public function enrich(array $entry, \Laxmidhar\LogLens\Services\LogParser $parser): array
    {
        $entry = parent::enrich($entry, $parser);

        // Show the message without the ", client: ..., server: ..." tail, which goes under Details.
        $cut = strpos((string) $entry['message'], ', client: ');
        if ($cut !== false) {
            $entry['text'] = substr((string) $entry['message'], 0, $cut);
        }

        return $entry;
    }

    protected function extra(array $entry): ?array
    {
        if (!preg_match(self::PATTERN, (string) ($entry['raw'] ?? ''), $m)) {
            return null;
        }

        $extra = ['process' => (int) $m[6]];
        if ($m[8] !== '') {
            $extra['connection'] = (int) $m[8];
        }

        preg_match_all(self::DETAILS, $m[9], $details, PREG_SET_ORDER);
        foreach ($details as $detail) {
            $extra[$detail[1]] = trim($detail[2], '"');
        }

        return $extra;
    }
}
