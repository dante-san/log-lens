@php
    use Laxmidhar\LogLens\Http\Controllers\AssetController;
    use Laxmidhar\LogLens\Services\LogFiles;

    $fileName = basename($currentFile);
    $fileId = $fileId ?? $fileName;
    $activeLevels = $ui->levels();
    $hiddenCount = count(array_filter(explode(',', $filters['hide'] ?? '')));
    $narrowed = \Laxmidhar\LogLens\Support\Filters::active(['hide' => ''] + $filters);
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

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
            document.documentElement.classList.add('ll-js');
            var rows = null;
            try { rows = localStorage.getItem('loglens-rows'); } catch (e) {}
            document.documentElement.setAttribute('data-rows', rows === 'full' ? 'full' : 'compact');
        })();
    </script>
    <link rel="stylesheet" href="{{ AssetController::url('loglens.css') }}">
    <script src="{{ AssetController::url('loglens.js') }}" defer></script>
</head>

<body data-ready="{{ ($ready ?? true) ? '1' : '0' }}">
    @include('loglens::partials.icons')

    <a class="ll-skip" href="#ll-entries">{{ __('loglens::ui.skip') }}</a>

    @include('loglens::partials.header')

    <main class="ll-main" id="ll-main">
        @if ($showProductionWarning)
            <div class="ll-banner ll-banner-warning" role="alert">
                <svg class="ll-icon" aria-hidden="true"><use href="#ll-i-alert"></use></svg>
                <div>
                    <strong>{{ __('loglens::ui.open_warning_title') }}</strong>
                    {{ __('loglens::ui.open_warning') }}
                    <a href="https://github.com/dante-san/log-lens#security" target="_blank" rel="noopener">{{ __('loglens::ui.open_warning_link') }}</a>
                </div>
            </div>
        @endif

        @foreach (['success' => 'll-i-check', 'error' => 'll-i-alert'] as $type => $icon)
            @if (session($type))
                <div class="ll-banner ll-banner-{{ $type }}" role="{{ $type === 'error' ? 'alert' : 'status' }}" data-dismissible>
                    <svg class="ll-icon" aria-hidden="true"><use href="#{{ $icon }}"></use></svg>
                    <div>{{ session($type) }}</div>
                    <button type="button" class="ll-icon-btn ll-banner-close" data-dismiss aria-label="{{ __('loglens::ui.close_message') }}">
                        <svg class="ll-icon" aria-hidden="true"><use href="#ll-i-x"></use></svg>
                    </button>
                </div>
            @endif
        @endforeach

        @if ($searchError)
            <div class="ll-banner ll-banner-warning" role="alert">
                <svg class="ll-icon" aria-hidden="true"><use href="#ll-i-alert"></use></svg>
                <div>{{ __('loglens::messages.pattern_invalid') }}</div>
            </div>
        @endif

        @include('loglens::partials.toolbar')

        <section class="ll-panel" aria-labelledby="ll-panel-title">
            <div class="ll-panel-head">
                <div class="ll-panel-heading">
                    <h1 class="ll-panel-title" id="ll-panel-title">
                        <svg class="ll-icon" aria-hidden="true"><use href="#ll-i-file"></use></svg>
                        @if (($currentFolder ?? '') !== '')
                            <span class="ll-folder">{{ $currentFolder }} /</span>
                        @endif
                        <span class="ll-truncate">{{ $fileName }}</span>
                        @if (isset($format) && $format->name() !== 'laravel')
                            <span class="ll-format">{{ $format->label() }}</span>
                        @endif
                    </h1>
                    <p class="ll-panel-meta" data-fill="meta">
                        @if (!($ready ?? true))
                            @if ($view !== 'groups' && $lastItem > 0)
                                {!! __('loglens::ui.showing_newest', ['range' => '<strong>' . number_format($firstItem) . '–' . number_format($lastItem) . '</strong>']) !!}
                                <span aria-hidden="true">·</span>
                            @endif
                            <span class="ll-counting">{{ __('loglens::ui.counting') }}</span>
                        @elseif ($view === 'groups')
                            {!! trans_choice('loglens::ui.group_count', $groupCount, ['n' => '<strong>' . number_format($groupCount) . '</strong>']) !!}
                            {!! trans_choice('loglens::ui.in_entries', $totalEntries, ['n' => '<strong>' . number_format($totalEntries) . '</strong>']) !!}
                        @elseif ($totalEntries > 0)
                            {!! __('loglens::ui.showing', [
                                'range' => '<strong>' . number_format($firstItem) . '–' . number_format($lastItem) . '</strong>',
                                'total' => '<strong>' . number_format($totalEntries) . '</strong>',
                            ]) !!}
                            {{ trans_choice('loglens::ui.entries_word', $totalEntries) }}
                        @else
                            {{ __('loglens::ui.no_entries') }}
                        @endif
                        @if (isset($fileSizes[$currentFile]))
                            <span aria-hidden="true">·</span> {{ $fileSizes[$currentFile] }}
                        @endif
                    </p>
                </div>

                <div class="ll-panel-actions">
                    @if ($liveInterval > 0 && $hasFiles)
                        <button type="button" class="ll-btn ll-btn-live" data-live aria-pressed="false"
                            title="{{ __('loglens::ui.live_title', ['seconds' => $liveInterval]) }}">
                            <span class="ll-live-dot" aria-hidden="true"></span>
                            <span>{{ __('loglens::ui.live') }}</span>
                        </button>
                    @endif
                    <a class="ll-btn" href="{{ $ui->url() }}">
                        <svg class="ll-icon" aria-hidden="true"><use href="#ll-i-refresh"></use></svg>
                        <span>{{ __('loglens::ui.refresh') }}</span>
                    </a>
                    @if ($hasFiles)
                        <a class="ll-btn" href="{{ LogFiles::route('loglens.download', $fileId) }}" data-no-loader>
                            <svg class="ll-icon" aria-hidden="true"><use href="#ll-i-download"></use></svg>
                            <span>{{ __('loglens::ui.download') }}</span>
                        </a>
                    @endif
                    @include('loglens::partials.more-menu')
                </div>
            </div>

            <div class="ll-subbar">
                <nav class="ll-tabs" aria-label="{{ __('loglens::ui.view_label') }}">
                    <a class="ll-tab" href="{{ $ui->url(['view' => 'entries', 'page' => null]) }}"
                        @if ($view === 'entries') aria-current="page" @endif>
                        <svg class="ll-icon" aria-hidden="true"><use href="#ll-i-list"></use></svg>
                        {{ __('loglens::ui.all_entries') }}
                    </a>
                    <a class="ll-tab" href="{{ $ui->url(['view' => 'groups', 'page' => null, 'group' => null]) }}"
                        @if ($view === 'groups') aria-current="page" @endif>
                        <svg class="ll-icon" aria-hidden="true"><use href="#ll-i-layers"></use></svg>
                        {{ __('loglens::ui.grouped') }}
                    </a>
                </nav>

                @if ($hasFilters)
                    <div class="ll-filter-note">
                        @if ($narrowed)
                        <span>
                            {{ __('loglens::ui.showing_only') }}
                            @if ($activeLevels !== []) <strong>{{ implode(', ', array_map(fn ($level) => __('loglens::ui.levels')[$level] ?? $level, $activeLevels)) }}</strong>@endif
                            @if (($filters['search'] ?? '') !== '') <strong>“{{ $filters['search'] }}”</strong>@if ($filters['regex'] === '1') {{ __('loglens::ui.pattern_note') }}@endif @endif
                            @if ($filters['from'] !== '' || $filters['to'] !== '')
                                <strong>{{ $filters['from'] !== '' ? str_replace('T', ' ', $filters['from']) : __('loglens::ui.range_start') }}
                                    – {{ $filters['to'] !== '' ? str_replace('T', ' ', $filters['to']) : __('loglens::ui.range_now') }}</strong>
                            @endif
                            @if ($filters['group'] !== '') <strong>{{ __('loglens::ui.one_group') }}</strong>@endif
                        </span>
                        @endif
                        @if ($hiddenCount > 0)
                            <span>{{ trans_choice('loglens::ui.hidden', $hiddenCount, ['n' => $hiddenCount]) }}
                                <a class="ll-link" href="{{ $ui->url(['hide' => null, 'page' => null]) }}">{{ __('loglens::ui.show_hidden') }}</a></span>
                        @endif
                        @if ($narrowed)
                        <a class="ll-link" href="{{ LogFiles::route('loglens.index', $fileId, $view === 'groups' ? ['view' => 'groups'] : []) }}">{{ __('loglens::ui.clear_filters') }}</a>
                        @endif
                    </div>
                @endif
                @if ($view === 'entries')
                    <div class="ll-subbar-tools">
                        @isset($perPageOptions)
                            <label class="ll-per-page">
                                <span>{{ __('loglens::ui.per_page') }}</span>
                                {{-- Part of the filter form, so changing it keeps the other filters. --}}
                                <select name="per_page" form="ll-filters" data-autosubmit>
                                    @foreach ($perPageOptions as $option)
                                        <option value="{{ $option === $defaultPerPage ? '' : $option }}" @selected($option === $perPage)>{{ $option }}</option>
                                    @endforeach
                                </select>
                            </label>
                        @endisset
                        <div class="ll-rows-switch" role="group" aria-label="{{ __('loglens::ui.rows_label') }}" title="{{ __('loglens::ui.keys.rows') }} (v)">
                            <button type="button" data-rows-set="compact" aria-pressed="true">{{ __('loglens::ui.rows_compact') }}</button>
                            <button type="button" data-rows-set="full" aria-pressed="false">{{ __('loglens::ui.rows_full') }}</button>
                        </div>
                    </div>
                @endif
            </div>

            @if ($groupLabel !== null && $view === 'entries')
                <div class="ll-group-note">
                    <span>{{ __('loglens::ui.entries_like') }} <code>{{ \Illuminate\Support\Str::limit($groupLabel, 160) }}</code></span>
                    <a class="ll-link" href="{{ $ui->url(['view' => 'groups', 'group' => null, 'page' => null]) }}">{{ __('loglens::ui.back_to_groups') }}</a>
                </div>
            @endif

            <div class="ll-fill" data-fill="timeline">@include('loglens::partials.timeline')</div>

            <div class="ll-live-pill" data-live-pill hidden>
                <button type="button" class="ll-btn ll-btn-primary" data-live-show>
                    <svg class="ll-icon" aria-hidden="true"><use href="#ll-i-chevron-up"></use></svg>
                    <span data-live-text></span>
                </button>
            </div>

            <div class="ll-fill" data-fill="list" data-fill-key="{{ $listKey ?? '' }}">
            @if ($view === 'groups' && !($ready ?? true))
                <div class="ll-empty" id="ll-entries" tabindex="-1">
                    <span class="ll-spinner" aria-hidden="true"></span>
                    <h2>{{ __('loglens::ui.counting') }}</h2>
                    <p>{{ __('loglens::ui.counting_groups') }}</p>
                </div>
            @elseif ($view === 'groups')
                @include('loglens::partials.groups')
            @elseif (count($logEntries) > 0)
                <ol class="ll-entries" id="ll-entries" aria-label="{{ __('loglens::ui.entries_label') }}">
                    @include('loglens::partials.rows')
                </ol>
            @else
                @include('loglens::partials.empty')
            @endif
            </div>

            @if ($view === 'entries')
                <div class="ll-fill" data-fill="pager">@include('loglens::partials.pagination')</div>
            @endif
        </section>

        <footer class="ll-footer">
            Log Lens v{{ $version }} ·
            <a class="ll-link" href="https://github.com/dante-san/log-lens" target="_blank" rel="noopener">GitHub</a> ·
            {{ __('loglens::ui.made_by') }} <a class="ll-link" href="https://github.com/dante-san" target="_blank" rel="noopener">Laxmidhar Maharana</a>
        </footer>
    </main>

    @include('loglens::partials.detail', ['entry' => $selectedEntry])
    @include('loglens::partials.dialogs')

    <div class="ll-toasts" id="ll-toasts" role="status" aria-live="polite"></div>

    {{-- Shown while the next page is being read. Big files can take a few seconds. --}}
    <div class="ll-progress" aria-hidden="true"></div>
    <div class="ll-loading" data-loading role="status" aria-live="polite" hidden>
        <span class="ll-spinner" aria-hidden="true"></span>
        <span class="ll-loading-text">
            <strong data-loading-text></strong>
            <span class="ll-loading-hint" data-loading-hint hidden>{{ __('loglens::ui.js.loading_slow') }}</span>
        </span>
    </div>

    <script type="application/json" id="ll-config">{!! json_encode([
        'file' => $fileId,
        'entryUrl' => route('loglens.entry'),
        'indexUrl' => route('loglens.index'),
        'tailUrl' => route('loglens.tail'),
        'size' => $fileSize,
        'liveInterval' => $liveInterval,
        'filters' => array_intersect_key($ui->query(), array_flip(['level', 'search', 'regex', 'from', 'to', 'group', 'hide'])),
        'text' => __('loglens::ui.js'),
    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
</body>

</html>
