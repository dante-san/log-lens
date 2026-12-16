<div class="ll-toolbar">
    <form class="ll-filters" id="ll-filters" method="GET" action="{{ route('loglens.index') }}" role="search">
        <div class="ll-field ll-field-file">
            <label for="ll-file">Log file</label>
            <select id="ll-file" name="file" data-autosubmit @disabled(!$hasFiles)>
                @forelse ($logFiles as $file)
                    <option value="{{ basename($file) }}" @selected($file === $currentFile)>
                        {{ basename($file) }} ({{ $fileSizes[$file] ?? '0 B' }})
                    </option>
                @empty
                    <option>No log files</option>
                @endforelse
            </select>
        </div>

        <div class="ll-field ll-field-search">
            <label for="ll-search">Search</label>
            <div class="ll-input-wrap">
                <svg class="ll-icon" aria-hidden="true"><use href="#ll-i-search"></use></svg>
                <input type="search" id="ll-search" name="search" value="{{ $filters['search'] ?? '' }}"
                    placeholder="Search messages and stack traces" autocomplete="off" spellcheck="false"
                    aria-describedby="ll-search-hint">
                <kbd class="ll-kbd" aria-hidden="true">/</kbd>
            </div>
            <div class="ll-field-hint">
                <span id="ll-search-hint">
                    @if (($filters['regex'] ?? '') === '1')
                        Searching with a pattern, for example <code>timeout|refused</code>.
                    @else
                        All words must match. <code>-word</code> leaves out, <code>"two words"</code> matches exactly.
                    @endif
                </span>
                <label class="ll-check">
                    <input type="checkbox" name="regex" value="1" @checked(($filters['regex'] ?? '') === '1')>
                    Pattern
                </label>
            </div>
        </div>

        <div class="ll-field ll-field-time">
            <label for="ll-from">From</label>
            <input type="datetime-local" id="ll-from" name="from" value="{{ $filters['from'] ?? '' }}" data-autosubmit>
        </div>

        <div class="ll-field ll-field-time">
            <label for="ll-to">To</label>
            <input type="datetime-local" id="ll-to" name="to" value="{{ $filters['to'] ?? '' }}" data-autosubmit>
        </div>

        @foreach (['level' => $filters['level'] ?? 'all', 'view' => $view, 'group' => $filters['group'] ?? ''] as $name => $value)
            @if ($value !== '' && $value !== 'all' && $value !== 'entries')
                <input type="hidden" name="{{ $name }}" value="{{ $value }}">
            @endif
        @endforeach

        <div class="ll-field ll-field-submit">
            <button type="submit" class="ll-btn ll-btn-primary">
                <svg class="ll-icon" aria-hidden="true"><use href="#ll-i-search"></use></svg>
                <span>Search</span>
            </button>
        </div>
    </form>

    <nav class="ll-levels" aria-label="Show entries by level">
        <a class="ll-chip" href="{{ $ui->url(['level' => 'all', 'page' => null]) }}"
            @if ($activeLevel === 'all') aria-current="true" @endif>
            All <span class="ll-chip-count">{{ number_format($fileTotal) }}</span>
        </a>
        @foreach ($levels as $level)
            @php $count = $stats[$level] ?? 0; @endphp
            @if ($count > 0 || in_array($level, ['error', 'warning', 'info', 'debug'], true) || $activeLevel === $level)
                <a class="ll-chip ll-chip-{{ $level }}" href="{{ $ui->url(['level' => $level, 'page' => null]) }}"
                    @if ($activeLevel === $level) aria-current="true" @endif>
                    <span class="ll-dot" aria-hidden="true"></span>
                    {{ ucfirst($level) }}
                    <span class="ll-chip-count">{{ number_format($count) }}</span>
                </a>
            @endif
        @endforeach
    </nav>
</div>
