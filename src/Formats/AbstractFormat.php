<?php

namespace Laxmidhar\LogLens\Formats;

use Laxmidhar\LogLens\Services\LogParser;

abstract class AbstractFormat implements LogFormat
{
    protected const MONTHS = [
        'jan' => '01', 'feb' => '02', 'mar' => '03', 'apr' => '04', 'may' => '05', 'jun' => '06',
        'jul' => '07', 'aug' => '08', 'sep' => '09', 'oct' => '10', 'nov' => '11', 'dec' => '12',
    ];

    /**
     * Level words used by other tools, mapped to PSR-3 levels.
     */
    protected const LEVEL_WORDS = [
        'emergency' => 'emergency', 'emerg' => 'emergency', 'panic' => 'emergency',
        'alert' => 'alert',
        'critical' => 'critical', 'crit' => 'critical', 'fatal' => 'critical',
        'error' => 'error', 'err' => 'error', 'severe' => 'error',
        'warning' => 'warning', 'warn' => 'warning',
        'notice' => 'notice',
        'info' => 'info', 'information' => 'info', 'informational' => 'info',
        'debug' => 'debug', 'trace' => 'debug', 'verbose' => 'debug',
    ];

    public function enrich(array $entry, LogParser $parser): array
    {
        $entry['text'] = $entry['message'];
        $entry['context_json'] = null;
        $entry['exception'] = $this->exception($entry);
        $entry['trace'] = rtrim((string) $entry['context'], "\n");
        $entry['frames'] = $parser->frames($entry['trace']);
        $extra = $this->extra($entry);
        $entry['extra'] = $extra === [] ? null : $extra;

        return $entry;
    }

    public function toText(array $entry): string
    {
        return ($entry['raw'] ?? $entry['message']) . "\n" . $entry['context'];
    }

    /**
     * Exception shown above the message, with keys class, code, message, file and line. Null for none.
     *
     * @param array<string, mixed> $entry
     * @return array<string, mixed>|null
     */
    protected function exception(array $entry): ?array
    {
        return null;
    }

    /**
     * Values shown under "Details".
     *
     * @param array<string, mixed> $entry
     * @return array<string, mixed>|null
     */
    protected function extra(array $entry): ?array
    {
        return null;
    }

    /**
     * A level word from the log, as a PSR-3 level. Unknown words count as $default.
     */
    protected function level(string $word, string $default = 'info'): string
    {
        $word = strtolower(trim($word));
        if (isset(self::LEVEL_WORDS[$word])) {
            return self::LEVEL_WORDS[$word];
        }
        if (str_starts_with($word, 'trace')) {
            return 'debug';
        }

        return $default;
    }

    /**
     * "Feb" -> "02".
     */
    protected function month(string $name): string
    {
        return self::MONTHS[strtolower(substr($name, 0, 3))] ?? '01';
    }
}
