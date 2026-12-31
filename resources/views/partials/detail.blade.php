<dialog class="ll-drawer" id="ll-detail" aria-labelledby="ll-detail-title"
    @if ($entry) data-open-on-load data-offset="{{ $entry['offset'] }}" @endif>
    <div class="ll-drawer-inner">
        <div class="ll-drawer-head">
            <div class="ll-drawer-title">
                <span class="ll-badge {{ $entry ? 'll-badge-' . strtolower($entry['level']) : '' }}" data-head-level>{{ $entry['level'] ?? '' }}</span>
                <h2 id="ll-detail-title">{{ __('loglens::ui.log_entry') }}</h2>
            </div>
            <div class="ll-drawer-tools">
                <button type="button" class="ll-icon-btn" data-step="-1" aria-label="{{ __('loglens::ui.newer_entry') }}" title="{{ __('loglens::ui.newer_entry') }} (k)">
                    <svg class="ll-icon" aria-hidden="true"><use href="#ll-i-chevron-up"></use></svg>
                </button>
                <button type="button" class="ll-icon-btn" data-step="1" aria-label="{{ __('loglens::ui.older_entry') }}" title="{{ __('loglens::ui.older_entry') }} (j)">
                    <svg class="ll-icon" aria-hidden="true"><use href="#ll-i-chevron-down"></use></svg>
                </button>
                <form method="dialog">
                    <button class="ll-icon-btn" aria-label="{{ __('loglens::ui.close') }}" title="{{ __('loglens::ui.close') }} (Esc)">
                        <svg class="ll-icon" aria-hidden="true"><use href="#ll-i-x"></use></svg>
                    </button>
                </form>
            </div>
        </div>

        <div class="ll-drawer-body" data-detail-body>
            @if ($entry)
                @include('loglens::partials.detail-body', ['entry' => $entry])
            @endif
        </div>

        <div class="ll-drawer-foot">
            <button type="button" class="ll-btn ll-btn-hide" data-hide-like title="{{ __('loglens::ui.hide_like_title') }}">
                <svg class="ll-icon" aria-hidden="true"><use href="#ll-i-eye-off"></use></svg>
                <span>{{ __('loglens::ui.hide_like') }}</span>
            </button>
            <button type="button" class="ll-btn" data-copy-link>
                <svg class="ll-icon" aria-hidden="true"><use href="#ll-i-link"></use></svg>
                <span>{{ __('loglens::ui.copy_link') }}</span>
            </button>
            <button type="button" class="ll-btn ll-btn-primary" data-copy-entry>
                <svg class="ll-icon" aria-hidden="true"><use href="#ll-i-copy"></use></svg>
                <span>{{ __('loglens::ui.copy_entry') }}</span>
            </button>
        </div>
    </div>
</dialog>
