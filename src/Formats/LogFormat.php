<?php

namespace Laxmidhar\LogLens\Formats;

use Laxmidhar\LogLens\Services\LogParser;

/**
 * A kind of log file Log Lens can read. Add your own by listing a class that implements this in
 * config('loglens.formats'); extending AbstractFormat is the easiest way.
 */
interface LogFormat
{
    /**
     * Short id, for example "laravel". Stored on each entry as "format".
     */
    public function name(): string;

    /**
     * Name shown on the page, for example "Laravel".
     */
    public function label(): string;

    /**
     * When $line is the first line of an entry, its parts; otherwise null and the line is added to the
     * entry above it. Keys: timestamp (starting "Y-m-d H:i:s" or ISO 8601), level (a PSR-3 level name),
     * message, and optionally env and context (text to start the entry's extra lines with).
     *
     * This runs for every line of the file, so keep it quick.
     *
     * @return array{timestamp: string, level: string, message: string, env?: string, context?: string}|null
     */
    public function start(string $line): ?array;

    /**
     * Add the keys the page shows: text, context_json, exception, trace, frames and extra.
     *
     * @param array<string, mixed> $entry
     * @return array<string, mixed>
     */
    public function enrich(array $entry, LogParser $parser): array;

    /**
     * The entry as it was in the file, ending with a new line. Used for "Download these results".
     *
     * @param array<string, mixed> $entry
     */
    public function toText(array $entry): string;
}
