@php
    use Laxmidhar\LogLens\Http\Controllers\AssetController;

    $fileName = basename($currentFile);
    $activeLevel = $filters['level'] ?? 'all';

    // Current filters, used to build every link on the page. Empty values and "all" are left out.
    $baseQuery = [
        'file' => $fileName,
        'level' => $activeLevel,
        'search' => $filters['search'] ?? '',
        'date' => $filters['date'] ?? '',
    ];
    $pageUrl = function (array $changes = []) use ($baseQuery) {
        $query = array_filter(
            array_merge($baseQuery, $changes),
            fn ($value) => $value !== null && $value !== '' && $value !== 'all' && $value !== 1
        );

        return route('loglens.index', $query);
    };

    // Escape text, then wrap each match of the search words in <mark>.
    $searchTerm = trim((string) ($filters['search'] ?? ''));
    $highlight = function (string $text) use ($searchTerm) {
        $safe = e($text);
        if ($searchTerm === '') {
            return $safe;
        }

        return preg_replace('/' . preg_quote(e($searchTerm), '/') . '/iu', '<mark>$0</mark>', $safe) ?? $safe;
    };
@endphp
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $fileName }} · Log Lens</title>
    <link rel="icon" href="{{ AssetController::url('favicon.ico') }}">
    <script>
        (function () {
            var theme = null;
            try { theme = localStorage.getItem('loglens-theme'); } catch (e) {}
            if (theme !== 'light' && theme !== 'dark') {
                theme = window.matchMedia && window.matchMedia('(prefers-color-scheme: light)').matches ? 'light' : 'dark';
            }
            document.documentElement.setAttribute('data-theme', theme);
        })();
    </script>
    <link rel="stylesheet" href="{{ AssetController::url('loglens.css') }}">
    <script src="{{ AssetController::url('loglens.js') }}" defer></script>
</head>

<body>
    @include('loglens::partials.icons')

    <a class="ll-skip" href="#ll-entries">Skip to log entries</a>

    @include('loglens::partials.header')

    <main class="ll-main" id="ll-main">
        @if ($showProductionWarning)
            <div class="ll-banner ll-banner-warning" role="alert">
                <svg class="ll-icon" aria-hidden="true"><use href="#ll-i-alert"></use></svg>
                <div>
                    <strong>Anyone can open this page.</strong>
                    This site is running in production and Log Lens has no login set up, so anyone with the link can read,
                    download and empty your logs.
                    <a href="https://github.com/dante-san/log-lens#security" target="_blank" rel="noopener">How to add a login</a>
                </div>
            </div>
        @endif

        @foreach (['success' => 'll-i-check', 'error' => 'll-i-alert'] as $type => $icon)
            @if (session($type))
                <div class="ll-banner ll-banner-{{ $type }}" role="{{ $type === 'error' ? 'alert' : 'status' }}" data-dismissible>
                    <svg class="ll-icon" aria-hidden="true"><use href="#{{ $icon }}"></use></svg>
                    <div>{{ session($type) }}</div>
                    <button type="button" class="ll-icon-btn ll-banner-close" data-dismiss aria-label="Close message">
                        <svg class="ll-icon" aria-hidden="true"><use href="#ll-i-x"></use></svg>
                    </button>
                </div>
            @endif
        @endforeach

        @include('loglens::partials.toolbar')

        <section class="ll-panel" aria-labelledby="ll-panel-title">
            <div class="ll-panel-head">
                <div class="ll-panel-heading">
                    <h1 class="ll-panel-title" id="ll-panel-title">
                        <svg class="ll-icon" aria-hidden="true"><use href="#ll-i-file"></use></svg>
                        <span class="ll-truncate">{{ $fileName }}</span>
                    </h1>
                    <p class="ll-panel-meta">
                        @if ($totalEntries > 0)
                            Showing <strong>{{ number_format($firstItem) }}–{{ number_format($lastItem) }}</strong>
                            of <strong>{{ number_format($totalEntries) }}</strong> {{ $totalEntries === 1 ? 'entry' : 'entries' }}
                        @else
                            No entries to show
                        @endif
                        @if (isset($fileSizes[$currentFile]))
                            <span aria-hidden="true">·</span> {{ $fileSizes[$currentFile] }}
                        @endif
                    </p>
                </div>

                <div class="ll-panel-actions">
                    <a class="ll-btn" href="{{ $pageUrl(['page' => $currentPage]) }}">
                        <svg class="ll-icon" aria-hidden="true"><use href="#ll-i-refresh"></use></svg>
                        <span>Refresh</span>
                    </a>
                    @if ($hasFiles)
                        <a class="ll-btn" href="{{ route('loglens.download', ['file' => $fileName]) }}">
                            <svg class="ll-icon" aria-hidden="true"><use href="#ll-i-download"></use></svg>
                            <span>Download</span>
                        </a>
                    @endif
                    @if ($canUpload)
                        <form class="ll-upload" id="ll-upload-form" method="POST" action="{{ route('loglens.upload') }}"
                            enctype="multipart/form-data">
                            @csrf
                            <label class="ll-btn" for="ll-upload-input">
                                <svg class="ll-icon" aria-hidden="true"><use href="#ll-i-upload"></use></svg>
                                <span>Upload</span>
                            </label>
                            <input class="ll-visually-hidden" type="file" id="ll-upload-input" name="logFile"
                                accept=".log,.txt" data-max-kb="{{ $uploadMaxKb }}">
                            <noscript><button class="ll-btn" type="submit">Send file</button></noscript>
                        </form>
                    @endif
                    @if ($canClear && $hasFiles)
                        <form id="ll-clear-form" method="POST" action="{{ route('loglens.clear', ['file' => $fileName]) }}">
                            @csrf
                            <button type="submit" class="ll-btn ll-btn-danger" data-confirm-clear>
                                <svg class="ll-icon" aria-hidden="true"><use href="#ll-i-trash"></use></svg>
                                <span>Empty file</span>
                            </button>
                        </form>
                    @endif
                </div>
            </div>

            @if ($hasFilters)
                <div class="ll-filter-note">
                    <span>
                        Filtered by
                        @if ($activeLevel !== 'all') <strong>{{ ucfirst($activeLevel) }}</strong>@endif
                        @if (($filters['search'] ?? '') !== '') <strong>“{{ $filters['search'] }}”</strong>@endif
                        @if (($filters['date'] ?? '') !== '') <strong>{{ $filters['date'] }}</strong>@endif
                    </span>
                    <a class="ll-link" href="{{ route('loglens.index', ['file' => $fileName]) }}">Clear filters</a>
                </div>
            @endif

            @if (count($logEntries) > 0)
                <ol class="ll-entries" id="ll-entries" aria-label="Log entries, newest first">
                    @foreach ($logEntries as $entry)
                        @include('loglens::partials.entry', ['entry' => $entry])
                    @endforeach
                </ol>
            @else
                <div class="ll-empty" id="ll-entries" tabindex="-1">
                    <svg class="ll-empty-icon" aria-hidden="true"><use href="#ll-i-inbox"></use></svg>
                    @if (!$hasFiles)
                        <h2>No log files yet</h2>
                        <p>Log Lens shows the .log and .txt files in <code>storage/logs</code>. They will show up here as soon as your app writes one.</p>
                    @elseif ($hasFilters)
                        <h2>Nothing matches these filters</h2>
                        <p>Try a different word, level or date.</p>
                        <a class="ll-btn" href="{{ route('loglens.index', ['file' => $fileName]) }}">Clear filters</a>
                    @elseif (is_file($currentFile) && filesize($currentFile) > 0)
                        <h2>No log entries found</h2>
                        <p>This file has text, but none of its lines start like a Laravel log entry, for example <code>[2026-01-31 14:05:00] local.ERROR: …</code></p>
                    @else
                        <h2>This file is empty</h2>
                        <p>New entries will show up here when your app writes them. Press Refresh to check again.</p>
                    @endif
                </div>
            @endif

            @include('loglens::partials.pagination')
        </section>

        <footer class="ll-footer">
            Log Lens v{{ $version }} ·
            <a class="ll-link" href="https://github.com/dante-san/log-lens" target="_blank" rel="noopener">GitHub</a> ·
            made by <a class="ll-link" href="https://github.com/dante-san" target="_blank" rel="noopener">Laxmidhar Maharana</a>
        </footer>
    </main>

    @include('loglens::partials.detail', ['entry' => $selectedEntry])
    @include('loglens::partials.dialogs')

    <div class="ll-toasts" id="ll-toasts" role="status" aria-live="polite"></div>

    <script type="application/json" id="ll-config">{!! json_encode([
        'file' => $fileName,
        'entryUrl' => route('loglens.entry'),
        'indexUrl' => route('loglens.index'),
    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES) !!}</script>
</body>

</html>
