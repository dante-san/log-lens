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
            <label for="ll-search">{{ __('loglens::ui.search') }}</label>
            <div class="ll-input-wrap">
                <svg class="ll-icon" aria-hidden="true"><use href="#ll-i-search"></use></svg>
                <input type="search" id="ll-search" name="search" value="{{ $filters['search'] ?? '' }}"
                    placeholder="{{ __('loglens::ui.search_placeholder') }}" autocomplete="off" spellcheck="false"
                    aria-describedby="ll-search-hint">
                <kbd class="ll-kbd" aria-hidden="true">/</kbd>
            </div>
            <div class="ll-field-hint">
                <span id="ll-search-hint">
                    {!! ($filters['regex'] ?? '') === '1' ? __('loglens::ui.search_hint_pattern') : __('loglens::ui.search_hint') !!}
                </span>
                <label class="ll-check">
                    <input type="checkbox" name="regex" value="1" @checked(($filters['regex'] ?? '') === '1')>
                    {{ __('loglens::ui.pattern') }}
                </label>
            </div>
        </div>

        <div class="ll-field ll-field-time">
            <label for="ll-from">{{ __('loglens::ui.from') }}</label>
            <input type="datetime-local" id="ll-from" name="from" value="{{ $filters['from'] ?? '' }}" data-autosubmit>
        </div>

        <div class="ll-field ll-field-time">
            <label for="ll-to">{{ __('loglens::ui.to') }}</label>
            <input type="datetime-local" id="ll-to" name="to" value="{{ $filters['to'] ?? '' }}" data-autosubmit>
        </div>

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
