<div class="ll-empty" id="ll-entries" tabindex="-1">
    <svg class="ll-empty-icon" aria-hidden="true"><use href="#ll-i-inbox"></use></svg>
    @if (!$hasFiles)
        <h2>No log files yet</h2>
        <p>Log Lens shows the .log and .txt files in <code>storage/logs</code>. They will show up here as soon as your app writes one.</p>
    @elseif ($hasFilters)
        <h2>Nothing matches these filters</h2>
        <p>Try a different word, level or time.</p>
        <a class="ll-btn" href="{{ route('loglens.index', ['file' => basename($currentFile)]) }}">Clear filters</a>
    @elseif (is_file($currentFile) && filesize($currentFile) > 0)
        <h2>No log entries found</h2>
        <p>This file has text, but none of its lines start like a Laravel log entry, for example <code>[2026-01-31 14:05:00] local.ERROR: …</code></p>
    @else
        <h2>This file is empty</h2>
        <p>New entries will show up here when your app writes them. Turn on Live or press Refresh to check again.</p>
    @endif
</div>
