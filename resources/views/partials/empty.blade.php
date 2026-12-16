<div class="ll-empty" id="ll-entries" tabindex="-1">
    <svg class="ll-empty-icon" aria-hidden="true"><use href="#ll-i-inbox"></use></svg>
    @if (!$hasFiles)
        <h2>{{ __('loglens::ui.none_files_title') }}</h2>
        <p>{!! __('loglens::ui.none_files', ['folder' => '<code>storage/logs</code>']) !!}</p>
    @elseif ($hasFilters)
        <h2>{{ __('loglens::ui.none_match_title') }}</h2>
        <p>{{ __('loglens::ui.none_match') }}</p>
        <a class="ll-btn" href="{{ \Laxmidhar\LogLens\Services\LogFiles::route('loglens.index', $fileId ?? basename($currentFile)) }}">{{ __('loglens::ui.clear_filters') }}</a>
    @elseif (is_file($currentFile) && filesize($currentFile) > 0)
        <h2>{{ __('loglens::ui.none_read_title') }}</h2>
        <p>{{ __('loglens::ui.none_read') }}</p>
    @else
        <h2>{{ __('loglens::ui.empty_title') }}</h2>
        <p>{{ __('loglens::ui.empty') }}</p>
    @endif
</div>
