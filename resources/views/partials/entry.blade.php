@php
    $level = strtolower($entry['level']);
    $time = str_replace('T', ' ', substr($entry['timestamp'], 0, 19));
    try {
        $relative = $entry['timestamp'] === '' ? '' : \Carbon\Carbon::parse($entry['timestamp'])->diffForHumans();
    } catch (\Throwable $e) {
        $relative = '';
    }
    $text = (string) ($entry['text'] ?? $entry['message']);
    $hasMore = !empty($entry['trace']) || !empty($entry['extra']);
    // When the search word is only in the stack trace or details, show the first line that has it.
    $matchLine = $ui->matchLine($text, (string) $entry['context']);
    // Full mode shows a short look at the details and the first steps in the app's own code.
    $previewExtra = !empty($entry['extra'])
        ? \Illuminate\Support\Str::limit((string) json_encode($entry['extra'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), 400)
        : '';
    $previewFrames = array_slice(array_values(array_filter($entry['frames'] ?? [], fn ($f) => empty($f['vendor']) && !empty($f['file']))), 0, 2);
@endphp
<li class="ll-entry ll-level-{{ $level }}">
    <a class="ll-entry-link" href="{{ $ui->url(['entry' => $entry['offset']]) }}" data-offset="{{ $entry['offset'] }}">
        <span class="ll-badge ll-badge-{{ $level }}">{{ $entry['level'] }}</span>
        <span class="ll-entry-time">
            <time datetime="{{ $entry['timestamp'] }}" title="{{ $relative }}">{{ $time }}</time>
            <span class="ll-entry-ago">{{ $relative }}</span>
        </span>
        <span class="ll-entry-body">
            <span class="ll-entry-msg">{{ $ui->highlight(\Illuminate\Support\Str::limit($text, 400)) }}</span>
            @if (!empty($entry['exception']))
                <span class="ll-entry-exc">{{ class_basename($entry['exception']['class']) }}
                    · {{ basename(str_replace('\\', '/', $entry['exception']['file'])) }}:{{ $entry['exception']['line'] }}</span>
            @endif
            @if ($matchLine !== null)
                <span class="ll-entry-exc">{{ $ui->highlight(\Illuminate\Support\Str::limit($matchLine, 200)) }}</span>
            @endif
            @if ($previewExtra !== '' || $previewFrames)
                <span class="ll-entry-preview" aria-hidden="true">
                    @if ($previewExtra !== '')
                        <span class="ll-entry-preview-extra">{{ $previewExtra }}</span>
                    @endif
                    @foreach ($previewFrames as $frame)
                        <span class="ll-entry-preview-frame">#{{ $frame['number'] ?? $loop->index }} {{ \Laxmidhar\LogLens\Support\Editor::shortPath($frame['file']) }}@if (!empty($frame['line'])):{{ $frame['line'] }}@endif @if (!empty($frame['call'])) {{ \Illuminate\Support\Str::limit($frame['call'], 80) }}@endif</span>
                    @endforeach
                </span>
            @endif
        </span>
        @if ($hasMore)
            <svg class="ll-icon ll-entry-more" aria-hidden="true"><use href="#ll-i-layers"></use></svg>
            <span class="ll-visually-hidden">{{ __('loglens::ui.has_more') }}</span>
        @endif
    </a>
</li>
