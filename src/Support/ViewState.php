<?php

namespace Laxmidhar\LogLens\Support;

use Illuminate\Support\HtmlString;
use Laxmidhar\LogLens\Services\LogParser;

/**
 * The filters on screen, and helpers the views use to build links and highlight matches.
 */
class ViewState
{
    public const KEYS = ['file', 'view', 'level', 'search', 'regex', 'from', 'to', 'group', 'hide', 'page', 'per_page'];

    private ?string $pattern;

    /**
     * @param array<string, mixed> $query current values for the keys in KEYS
     */
    public function __construct(public array $query)
    {
        $this->pattern = LogParser::highlightPattern(
            (string) ($query['search'] ?? ''),
            ($query['regex'] ?? '') === '1'
        );
    }

    /**
     * Address of the viewer with some filters changed. Empty and default values are left out.
     *
     * @param array<string, mixed> $changes
     */
    public function url(array $changes = []): string
    {
        return route('loglens.index', $this->query($changes));
    }

    /**
     * @param array<string, mixed> $changes
     * @return array<string, mixed>
     */
    public function query(array $changes = []): array
    {
        $query = array_merge(array_intersect_key($this->query, array_flip(self::KEYS)), $changes);

        return array_filter($query, function ($value, $key) {
            if ($value === null || $value === '' || $value === false) {
                return false;
            }

            return !(($key === 'level' && $value === 'all')
                || ($key === 'page' && (int) $value === 1)
                || ($key === 'view' && $value === 'entries')
                || ($key === 'regex' && $value !== '1'));
        }, ARRAY_FILTER_USE_BOTH);
    }

    /**
     * The level filter with one level added, or taken out when it was already picked.
     */
    public function toggleLevel(string $level): string
    {
        $picked = $this->levels();
        $picked = in_array($level, $picked, true) ? array_diff($picked, [$level]) : [...$picked, $level];

        return implode(',', array_intersect(LogParser::LEVELS, $picked)) ?: 'all';
    }

    /**
     * @return array<int, string> the picked levels; empty means all
     */
    public function levels(): array
    {
        $level = $this->get('level', 'all');

        return $level === 'all' || $level === '' ? [] : explode(',', $level);
    }

    public function get(string $key, string $default = ''): string
    {
        return (string) ($this->query[$key] ?? $default);
    }

    /**
     * Escaped text with search matches wrapped in <mark>.
     */
    public function highlight(string $text): HtmlString
    {
        if ($this->pattern === null || $text === '') {
            return new HtmlString(e($text));
        }

        if (@preg_match_all($this->pattern, $text, $matches, PREG_OFFSET_CAPTURE) === false || $matches[0] === []) {
            return new HtmlString(e($text));
        }

        $html = '';
        $position = 0;
        foreach ($matches[0] as [$match, $offset]) {
            if ($match === '' || $offset < $position) {
                continue;
            }
            $html .= e(substr($text, $position, $offset - $position)) . '<mark>' . e($match) . '</mark>';
            $position = $offset + strlen($match);
        }

        return new HtmlString($html . e(substr($text, $position)));
    }

    /**
     * When the search only matched the stack trace or details, the first line there that matches.
     */
    public function matchLine(string $text, string $context): ?string
    {
        if ($this->pattern === null || @preg_match($this->pattern, $text) === 1) {
            return null;
        }

        foreach (explode("\n", $context) as $line) {
            if (@preg_match($this->pattern, $line) === 1) {
                return trim($line);
            }
        }

        return null;
    }
}
