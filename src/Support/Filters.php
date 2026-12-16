<?php

namespace Laxmidhar\LogLens\Support;

use Illuminate\Http\Request;

/**
 * Reads the filters from a request. Shared by the page and the JSON API.
 */
class Filters
{
    /**
     * "date" (from 1.0) becomes a from/to range for the whole day.
     *
     * @return array{level:string, search:string, regex:string, date:string, from:string, to:string, group:string}
     */
    public static function fromRequest(Request $request): array
    {
        $date = (string) $request->query('date', '');
        $from = (string) $request->query('from', '');
        $to = (string) $request->query('to', '');

        if ($date !== '' && $from === '' && $to === '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            $from = $date . 'T00:00';
            $to = $date . 'T23:59';
        }

        $group = (string) $request->query('group', '');

        return [
            'level' => strtolower((string) $request->query('level', 'all')) ?: 'all',
            'search' => (string) $request->query('search', ''),
            'regex' => in_array($request->query('regex'), ['1', 'true'], true) ? '1' : '',
            'date' => $date,
            'from' => self::cleanTime($from),
            'to' => self::cleanTime($to),
            'group' => preg_match('/^[a-f0-9]{12}$/', $group) ? $group : '',
        ];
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
            || ($filters['group'] ?? '') !== '';
    }

    private static function cleanTime(string $value): string
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}(T\d{2}:\d{2})?$/', $value) ? $value : '';
    }
}
