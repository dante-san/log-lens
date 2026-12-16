@php
    use Laxmidhar\LogLens\Http\Controllers\AssetController;

    $fileName = basename($currentFile);
    $activeLevel = $filters['level'] ?? 'all';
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

        @if ($searchError)
            <div class="ll-banner ll-banner-warning" role="alert">
                <svg class="ll-icon" aria-hidden="true"><use href="#ll-i-alert"></use></svg>
                <div>{{ $searchError }}</div>
            </div>
        @endif

        @include('loglens::partials.toolbar')

        <section class="ll-panel" aria-labelledby="ll-panel-title">
            <div class="ll-panel-head">
                <div class="ll-panel-heading">
                    <h1 class="ll-panel-title" id="ll-panel-title">
                        <svg class="ll-icon" aria-hidden="true"><use href="#ll-i-file"></use></svg>
                        <span class="ll-truncate">{{ $fileName }}</span>
                    </h1>
                    <p class="ll-panel-meta">
                        @if ($view === 'groups')
                            <strong>{{ number_format($groupCount) }}</strong> different {{ $groupCount === 1 ? 'message' : 'messages' }}
                            in <strong>{{ number_format($totalEntries) }}</strong> {{ $totalEntries === 1 ? 'entry' : 'entries' }}
                        @elseif ($totalEntries > 0)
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
                    @if ($liveInterval > 0 && $hasFiles)
                        <button type="button" class="ll-btn ll-btn-live" data-live aria-pressed="false"
                            title="Check for new entries every {{ $liveInterval }} seconds">
                            <span class="ll-live-dot" aria-hidden="true"></span>
                            <span>Live</span>
                        </button>
                    @endif
                    <a class="ll-btn" href="{{ $ui->url() }}">
                        <svg class="ll-icon" aria-hidden="true"><use href="#ll-i-refresh"></use></svg>
                        <span>Refresh</span>
                    </a>
                    @if ($hasFiles)
                        <a class="ll-btn" href="{{ route('loglens.download', ['file' => $fileName]) }}">
                            <svg class="ll-icon" aria-hidden="true"><use href="#ll-i-download"></use></svg>
                            <span>Download</span>
                        </a>
                    @endif
                    @include('loglens::partials.more-menu')
                </div>
            </div>

            <div class="ll-subbar">
                <nav class="ll-tabs" aria-label="View">
                    <a class="ll-tab" href="{{ $ui->url(['view' => 'entries', 'page' => null]) }}"
                        @if ($view === 'entries') aria-current="page" @endif>
                        <svg class="ll-icon" aria-hidden="true"><use href="#ll-i-list"></use></svg>
                        All entries
                    </a>
                    <a class="ll-tab" href="{{ $ui->url(['view' => 'groups', 'page' => null, 'group' => null]) }}"
                        @if ($view === 'groups') aria-current="page" @endif>
                        <svg class="ll-icon" aria-hidden="true"><use href="#ll-i-layers"></use></svg>
                        Grouped
                    </a>
                </nav>

                @if ($hasFilters)
                    <div class="ll-filter-note">
                        <span>
                            Showing only
                            @if ($activeLevel !== 'all') <strong>{{ ucfirst($activeLevel) }}</strong>@endif
                            @if (($filters['search'] ?? '') !== '') <strong>“{{ $filters['search'] }}”</strong>@if ($filters['regex'] === '1') (pattern)@endif @endif
                            @if ($filters['from'] !== '' || $filters['to'] !== '')
                                <strong>{{ $filters['from'] !== '' ? str_replace('T', ' ', $filters['from']) : 'start' }}
                                    – {{ $filters['to'] !== '' ? str_replace('T', ' ', $filters['to']) : 'now' }}</strong>
                            @endif
                            @if ($filters['group'] !== '') <strong>one group</strong>@endif
                        </span>
                        <a class="ll-link" href="{{ route('loglens.index', ['file' => $fileName] + ($view === 'groups' ? ['view' => 'groups'] : [])) }}">Clear filters</a>
                    </div>
                @endif
            </div>

            @if ($groupLabel !== null && $view === 'entries')
                <div class="ll-group-note">
                    <span>Entries like <code>{{ \Illuminate\Support\Str::limit($groupLabel, 160) }}</code></span>
                    <a class="ll-link" href="{{ $ui->url(['view' => 'groups', 'group' => null, 'page' => null]) }}">Back to groups</a>
                </div>
            @endif

            @include('loglens::partials.timeline')

            <div class="ll-live-pill" data-live-pill hidden>
                <button type="button" class="ll-btn ll-btn-primary" data-live-show>
                    <svg class="ll-icon" aria-hidden="true"><use href="#ll-i-chevron-up"></use></svg>
                    <span data-live-text></span>
                </button>
            </div>

            @if ($view === 'groups')
                @include('loglens::partials.groups')
            @elseif (count($logEntries) > 0)
                <ol class="ll-entries" id="ll-entries" aria-label="Log entries, newest first">
                    @include('loglens::partials.rows')
                </ol>
            @else
                @include('loglens::partials.empty')
            @endif

            @if ($view === 'entries')
                @include('loglens::partials.pagination')
            @endif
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
        'tailUrl' => route('loglens.tail'),
        'size' => $fileSize,
        'liveInterval' => $liveInterval,
        'filters' => array_intersect_key($ui->query(), array_flip(['level', 'search', 'regex', 'from', 'to'])),
    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES) !!}</script>
</body>

</html>
