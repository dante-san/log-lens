@php
    $fileGroups = $fileGroups ?? ['' => array_map(fn ($path) => ['id' => basename($path), 'path' => $path, 'name' => basename($path)], $logFiles)];
@endphp
<div class="ll-toolbar">
    <form class="ll-filters" id="ll-filters" method="GET" action="{{ route('loglens.index') }}" role="search">
        <div class="ll-field ll-field-file">
            <label for="ll-file">{{ __('loglens::ui.log_file') }}</label>
            <select id="ll-file" name="file" data-autosubmit @disabled(!$hasFiles)>
                @forelse ($fileGroups as $folder => $files)
                    @if ($folder !== '' || count($fileGroups) > 1)<optgroup label="{{ $folder !== '' ? $folder : __('loglens::ui.top_folder') }}">@endif
                    @foreach ($files as $file)
                        <option value="{{ $file['id'] }}" @selected($file['path'] === $currentFile)>
                            {{ $file['name'] }} ({{ $fileSizes[$file['path']] ?? '0 B' }})
                        </option>
                    @endforeach
                    @if ($folder !== '' || count($fileGroups) > 1)</optgroup>@endif
                @empty
                    <option>{{ __('loglens::ui.no_files') }}</option>
                @endforelse
            </select>
        </div>

        <div class="ll-field ll-field-search">
            @php $byPattern = ($filters['regex'] ?? '') === '1'; @endphp
            <div class="ll-label-row">
                <label for="ll-search">{{ __('loglens::ui.search') }}</label>
                <button type="button" class="ll-link" data-open-search-help aria-haspopup="dialog">
                    {{ $byPattern ? __('loglens::ui.pattern_on') : __('loglens::ui.search_help') }}
                </button>
            </div>
            <div class="ll-input-wrap">
                <svg class="ll-icon" aria-hidden="true"><use href="#ll-i-search"></use></svg>
                <input type="search" id="ll-search" name="search" value="{{ $filters['search'] ?? '' }}"
                    placeholder="{{ __('loglens::ui.search_placeholder') }}" autocomplete="off" spellcheck="false">
                <kbd class="ll-kbd" aria-hidden="true">/</kbd>
            </div>
            <input type="hidden" name="regex" value="{{ $byPattern ? '1' : '' }}" data-search-pattern>
        </div>

        @foreach (['from', 'to'] as $end)
            @php $time = ($filters[$end] ?? '') !== '' ? rescue(fn () => \Illuminate\Support\Carbon::parse($filters[$end]), null, false) : null; @endphp
            <div class="ll-field ll-field-time">
                <label for="ll-{{ $end }}" id="ll-{{ $end }}-label">{{ __('loglens::ui.' . $end) }}</label>
                {{-- With JavaScript the button and our own calendar take the place of the browser's date box. --}}
                <input type="datetime-local" id="ll-{{ $end }}" name="{{ $end }}" value="{{ $filters[$end] ?? '' }}" data-autosubmit data-time-field>
                <button type="button" class="ll-time-btn @if (!$time) is-empty @endif" id="ll-{{ $end }}-button" data-open-calendar="ll-{{ $end }}"
                    aria-haspopup="dialog" aria-labelledby="ll-{{ $end }}-label ll-{{ $end }}-button">
                    <span>{{ $time ? $time->translatedFormat('j M Y, H:i') : __('loglens::ui.any_time') }}</span>
                    <svg class="ll-icon" aria-hidden="true"><use href="#ll-i-calendar"></use></svg>
                </button>
            </div>
        @endforeach

        @foreach (['level' => $filters['level'] ?? 'all', 'view' => $view, 'group' => $filters['group'] ?? '', 'hide' => $filters['hide'] ?? ''] as $name => $value)
            @if ($value !== '' && $value !== 'all' && $value !== 'entries')
                <input type="hidden" name="{{ $name }}" value="{{ $value }}">
            @endif
        @endforeach

        <div class="ll-field ll-field-submit">
            <button type="submit" class="ll-btn ll-btn-primary">
                <svg class="ll-icon" aria-hidden="true"><use href="#ll-i-search"></use></svg>
                <span>{{ __('loglens::ui.search') }}</span>
            </button>
        </div>
    </form>

    @php
        $counted = $statsReady ?? true;
        $quickTimes = [
            'hour' => now()->subHour()->format('Y-m-d\TH:i'),
            'today' => now()->startOfDay()->format('Y-m-d\TH:i'),
            'week' => now()->subDays(7)->format('Y-m-d\TH:i'),
        ];
    @endphp
    <div class="ll-filter-row">
    <nav class="ll-levels" aria-label="{{ __('loglens::ui.levels_label') }}" data-fill="levels">
        <a class="ll-chip" href="{{ $ui->url(['level' => 'all', 'page' => null]) }}"
            @if ($ui->levels() === []) aria-current="true" @endif>
            {{ __('loglens::ui.all') }} <span class="ll-chip-count">{{ $counted ? number_format($fileTotal) : '…' }}</span>
        </a>
        @foreach ($levels as $level)
            @php
                $count = $stats[$level] ?? 0;
                $picked = in_array($level, $ui->levels(), true);
            @endphp
            @if ($count > 0 || in_array($level, ['error', 'warning', 'info', 'debug'], true) || $picked)
                <a class="ll-chip ll-chip-{{ $level }}" href="{{ $ui->url(['level' => $ui->toggleLevel($level), 'page' => null]) }}"
                    @if ($picked) aria-current="true" @endif>
                    <span class="ll-dot" aria-hidden="true"></span>
                    {{ __('loglens::ui.levels.' . $level) }}
                    <span class="ll-chip-count">{{ $counted ? number_format($count) : '…' }}</span>
                </a>
            @endif
        @endforeach
    </nav>
    @if ($hasFiles)
        <nav class="ll-quick" aria-label="{{ __('loglens::ui.quick_label') }}">
            @foreach ($quickTimes as $key => $start)
                @php $picked = ($filters['from'] ?? '') === $start && ($filters['to'] ?? '') === ''; @endphp
                <a href="{{ $ui->url(['from' => $picked ? null : $start, 'to' => null, 'page' => null]) }}"
                    @if ($picked) aria-current="true" @endif>{{ __('loglens::ui.quick.' . $key) }}</a>
            @endforeach
        </nav>
    @endif
    </div>
</div>
