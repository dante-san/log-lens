<header class="ll-topbar">
    <a class="ll-brand" href="{{ route('loglens.index') }}">
        <img src="{{ \Laxmidhar\LogLens\Http\Controllers\AssetController::url('mark.png') }}" width="28" height="28" alt="">
        <span class="ll-brand-name">Log Lens</span>
        <span class="ll-version">v{{ $version }}</span>
    </a>

    <div class="ll-topbar-actions">
        <button type="button" class="ll-icon-btn" data-open-help aria-label="{{ __('loglens::ui.shortcuts') }}" title="{{ __('loglens::ui.shortcuts') }} (?)">
            <svg class="ll-icon" aria-hidden="true"><use href="#ll-i-keyboard"></use></svg>
        </button>
        <button type="button" class="ll-icon-btn" data-theme-toggle aria-label="{{ __('loglens::ui.switch_theme') }}" title="{{ __('loglens::ui.switch_theme') }}">
            <svg class="ll-icon ll-show-dark" aria-hidden="true"><use href="#ll-i-sun"></use></svg>
            <svg class="ll-icon ll-show-light" aria-hidden="true"><use href="#ll-i-moon"></use></svg>
        </button>
    </div>
</header>
