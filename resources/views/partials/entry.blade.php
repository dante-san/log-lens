@php
    $level = strtolower($entry['level']);
    $time = str_replace('T', ' ', substr($entry['timestamp'], 0, 19));
    try {
        $relative = \Carbon\Carbon::parse($entry['timestamp'])->diffForHumans();
    } catch (\Throwable $e) {
        $relative = '';
    }
    $text = (string) ($entry['text'] ?? $entry['message']);
    $hasMore = !empty($entry['trace']) || !empty($entry['extra']);

    // When the search word is only in the stack trace or details, show the first line that has it.
    $matchLine = null;
    if ($searchTerm !== '' && stripos($text, $searchTerm) === false) {
        foreach (explode("\n", (string) $entry['context']) as $line) {
            if (stripos($line, $searchTerm) !== false) {
                $matchLine = trim($line);
                break;
            }
        }
    }
@endphp
<li class="ll-entry ll-level-{{ $level }}">
    <a class="ll-entry-link" href="{{ $pageUrl(['page' => $currentPage, 'entry' => $entry['offset']]) }}"
        data-offset="{{ $entry['offset'] }}">
        <span class="ll-badge ll-badge-{{ $level }}">{{ $entry['level'] }}</span>
        <span class="ll-entry-time">
            <time datetime="{{ $entry['timestamp'] }}" title="{{ $relative }}">{{ $time }}</time>
            <span class="ll-entry-ago">{{ $relative }}</span>
        </span>
        <span class="ll-entry-body">
            <span class="ll-entry-msg">{!! $highlight(\Illuminate\Support\Str::limit($text, 400)) !!}</span>
            @if (!empty($entry['exception']))
                <span class="ll-entry-exc">{{ class_basename(str_replace('\\\\', '\\', $entry['exception']['class'])) }}
                    · {{ basename(str_replace('\\', '/', $entry['exception']['file'])) }}:{{ $entry['exception']['line'] }}</span>
            @endif
            @if ($matchLine !== null)
                <span class="ll-entry-exc">{!! $highlight(\Illuminate\Support\Str::limit($matchLine, 200)) !!}</span>
            @endif
        </span>
        @if ($hasMore)
            <svg class="ll-icon ll-entry-more" aria-hidden="true"><use href="#ll-i-layers"></use></svg>
            <span class="ll-visually-hidden">Has more details</span>
        @endif
    </a>
</li>
