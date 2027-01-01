<?php

namespace Laxmidhar\LogLens\Support;

use Illuminate\Http\Request;
use Laxmidhar\LogLens\Services\LogParser;

/**
 * Reads the filters from a request. Shared by the page and the JSON API.
 */
class Filters
{
    /** Most messages that can be hidden at once, so the address stays short enough. */
    public const MAX_HIDDEN = 20;

    /**
     * "date" (from 1.0) becomes a from/to range for the whole day.
     *
     * @return array{level:string, search:string, regex:string, date:string, from:string, to:string, group:string, hide:string}
     */
    public static function fromRequest(Request $request): array
    {
        $date = self::text($request, 'date');
        $from = self::text($request, 'from');
        $to = self::text($request, 'to');

        if ($date !== '' && $from === '' && $to === '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            $from = $date . 'T00:00';
            $to = $date . 'T23:59';
        }

        $group = self::text($request, 'group');

        return [
            'level' => self::cleanLevels($request->query('level')),
            'search' => self::text($request, 'search'),
            'regex' => in_array($request->query('regex'), ['1', 'true'], true) ? '1' : '',
            'date' => $date,
            'from' => self::cleanTime($from),
            'to' => self::cleanTime($to),
            'group' => preg_match('/^[a-f0-9]{12}$/', $group) ? $group : '',
            'hide' => self::cleanHashes($request->query('hide')),
        ];
    }

    /**
     * One value from the address, as text. Anything else, such as ?search[]=a, counts as not given.
     */
    public static function text(Request $request, string $key): string
    {
        $value = $request->query($key);

        return is_string($value) ? mb_scrub($value, 'UTF-8') : '';
    }

    /**
     * @param array<string, string> $filters
     */
    public static function active(array $filters): bool
    {
        return ($filters['level'] ?? 'all') !== 'all'
            || ($filters['search'] ?? '') !== ''
            || ($filters['date'] ?? '') !== ''
            || ($filters['from'] ?? '') !== ''
            || ($filters['to'] ?? '') !== ''
            || ($filters['group'] ?? '') !== ''
            || ($filters['hide'] ?? '') !== '';
    }

    /**
     * One level or several with commas, always in the same order. "all" when none or every level is picked.
     */
    private static function cleanLevels(mixed $value): string
    {
        $asked = self::parts($value);
        $known = array_values(array_intersect(LogParser::LEVELS, $asked));

        if ($asked === [] || in_array('all', $asked, true) || count($known) === count(LogParser::LEVELS)) {
            return 'all';
        }

        // Only unknown levels: keep them, so the page says nothing matches instead of showing everything.
        return implode(',', $known ?: $asked);
    }

    private static function cleanHashes(mixed $value): string
    {
        $hashes = array_filter(self::parts($value), fn ($part) => preg_match('/^[a-f0-9]{12}$/', $part) === 1);

        return implode(',', array_slice(array_unique($hashes), -self::MAX_HIDDEN));
    }

    /**
     * @return array<int, string>
     */
    private static function parts(mixed $value): array
    {
        return is_string($value)
            ? array_values(array_filter(array_map('trim', explode(',', strtolower($value))), fn ($part) => $part !== ''))
            : [];
    }

    private static function cleanTime(string $value): string
    {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:T(\d{2}):(\d{2}))?$/', $value, $m)) {
            return '';
        }

        $real = checkdate((int) $m[2], (int) $m[3], (int) $m[1]) && (int) ($m[4] ?? 0) < 24 && (int) ($m[5] ?? 0) < 60;

        return $real ? $value : '';
    }
}
