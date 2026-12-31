@if ($canClear && $hasFiles)
    <dialog class="ll-modal" id="ll-confirm-clear" aria-labelledby="ll-confirm-clear-title" aria-describedby="ll-confirm-clear-text"
        data-form="ll-clear-form">
        <form method="dialog" class="ll-modal-inner">
            <h2 id="ll-confirm-clear-title">{{ __('loglens::ui.clear_title') }}</h2>
            <p id="ll-confirm-clear-text">{!! __('loglens::ui.clear_text', ['name' => e(basename($currentFile))]) !!}</p>
            <div class="ll-modal-actions">
                <button class="ll-btn" value="cancel" autofocus>{{ __('loglens::ui.cancel') }}</button>
                <button class="ll-btn ll-btn-danger" value="confirm">{{ __('loglens::ui.empty_file') }}</button>
            </div>
        </form>
    </dialog>
@endif

@if (($canDelete ?? false) && $hasFiles)
    <dialog class="ll-modal" id="ll-confirm-delete" aria-labelledby="ll-confirm-delete-title" aria-describedby="ll-confirm-delete-text"
        data-form="ll-delete-form">
        <form method="dialog" class="ll-modal-inner">
            <h2 id="ll-confirm-delete-title">{{ __('loglens::ui.delete_title') }}</h2>
            <p id="ll-confirm-delete-text">{!! __('loglens::ui.delete_text', ['name' => e(basename($currentFile))]) !!}</p>
            <div class="ll-modal-actions">
                <button class="ll-btn" value="cancel" autofocus>{{ __('loglens::ui.cancel') }}</button>
                <button class="ll-btn ll-btn-danger" value="confirm">{{ __('loglens::ui.delete_file') }}</button>
            </div>
        </form>
    </dialog>
@endif

<dialog class="ll-modal" id="ll-help" aria-labelledby="ll-help-title">
    <form method="dialog" class="ll-modal-inner">
        <h2 id="ll-help-title">{{ __('loglens::ui.shortcuts') }}</h2>
        <dl class="ll-shortcuts">
            @foreach ([
                'search' => ['/'],
                'move' => ['j', 'k'],
                'open' => ['Enter'],
                'close' => ['Esc'],
                'pages' => ['[', ']'],
                'groups' => ['g'],
                'live' => ['l'],
                'rows' => ['v'],
                'theme' => ['t'],
                'help' => ['?'],
            ] as $key => $keys)
                <div>
                    <dt>@foreach ($keys as $k)<kbd class="ll-kbd">{{ $k }}</kbd>@if (!$loop->last) @endif @endforeach</dt>
                    <dd>{{ __('loglens::ui.keys.' . $key) }}</dd>
                </div>
            @endforeach
        </dl>
        <div class="ll-modal-actions">
            <button class="ll-btn ll-btn-primary" autofocus>{{ __('loglens::ui.got_it') }}</button>
        </div>
    </form>
</dialog>

@include('loglens::partials.search-help')
@include('loglens::partials.calendar')
