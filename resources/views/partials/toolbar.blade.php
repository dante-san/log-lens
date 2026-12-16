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
            <span class="ll-visually-hidden" id="ll-search-hint">Press Enter to search.</span>
        </div>

        <div class="ll-field ll-field-date">
            <label for="ll-date">Date</label>
            <input type="date" id="ll-date" name="date" value="{{ $filters['date'] ?? '' }}" data-autosubmit>
        </div>

        @if (($filters['level'] ?? 'all') !== 'all')
            <input type="hidden" name="level" value="{{ $filters['level'] }}">
        @endif

        <div class="ll-field ll-field-submit">
            <button type="submit" class="ll-btn ll-btn-primary">
                <svg class="ll-icon" aria-hidden="true"><use href="#ll-i-search"></use></svg>
                <span>Search</span>
            </button>
        </div>
    </form>

    <nav class="ll-levels" aria-label="Show entries by level">
        <a class="ll-chip" href="{{ $pageUrl(['level' => 'all', 'page' => null]) }}"
            @if ($activeLevel === 'all') aria-current="true" @endif>
            All <span class="ll-chip-count">{{ number_format($fileTotal) }}</span>
        </a>
        @foreach ($levels as $level)
            @php $count = $stats[$level] ?? 0; @endphp
            @if ($count > 0 || in_array($level, ['error', 'warning', 'info', 'debug'], true) || $activeLevel === $level)
                <a class="ll-chip ll-chip-{{ $level }}" href="{{ $pageUrl(['level' => $level, 'page' => null]) }}"
                    @if ($activeLevel === $level) aria-current="true" @endif>
                    <span class="ll-dot" aria-hidden="true"></span>
                    {{ ucfirst($level) }}
                    <span class="ll-chip-count">{{ number_format($count) }}</span>
                </a>
            @endif
        @endforeach
    </nav>
</div>
