@php
    use Laxmidhar\LogLens\Services\LogFiles;

    $fileId = $fileId ?? $fileName;
    $showMenu = $hasFiles && ($hasFilters || $canClear || $canDelete) || $canUpload;
@endphp
@if ($showMenu)
    <details class="ll-menu" data-menu>
        <summary class="ll-btn" aria-label="{{ __('loglens::ui.more_actions') }}">
            <svg class="ll-icon" aria-hidden="true"><use href="#ll-i-more"></use></svg>
            <span>{{ __('loglens::ui.more') }}</span>
        </summary>
        <div class="ll-menu-list">
            @if ($hasFiles && $hasFilters)
                <a class="ll-menu-item" href="{{ LogFiles::route('loglens.download', $fileId, array_diff_key($ui->query(), array_flip(['file', 'page', 'view', 'per_page']))) }}" data-no-loader>
                    <svg class="ll-icon" aria-hidden="true"><use href="#ll-i-download"></use></svg>
                    {{ __('loglens::ui.download_results') }}
                </a>
            @endif
            @if ($canUpload)
                <form class="ll-upload" id="ll-upload-form" method="POST" action="{{ route('loglens.upload') }}"
                    enctype="multipart/form-data">
                    @csrf
                    <label class="ll-menu-item" for="ll-upload-input">
                        <svg class="ll-icon" aria-hidden="true"><use href="#ll-i-upload"></use></svg>
                        {{ __('loglens::ui.upload') }}
                    </label>
                    <input class="ll-visually-hidden" type="file" id="ll-upload-input" name="logFile"
                        accept=".log,.txt" data-max-kb="{{ $uploadMaxKb }}">
                    <noscript><button class="ll-btn" type="submit">{{ __('loglens::ui.send_file') }}</button></noscript>
                </form>
            @endif
            @if ($hasFiles && ($canClear || $canDelete))
                <hr class="ll-menu-sep">
            @endif
            @if ($canClear && $hasFiles)
                <form id="ll-clear-form" method="POST" action="{{ LogFiles::route('loglens.clear', $fileId) }}">
                    @csrf
                    <button type="submit" class="ll-menu-item ll-menu-danger" data-confirm="ll-confirm-clear">
                        <svg class="ll-icon" aria-hidden="true"><use href="#ll-i-eraser"></use></svg>
                        {{ __('loglens::ui.empty_file') }}
                    </button>
                </form>
            @endif
            @if ($canDelete && $hasFiles)
                <form id="ll-delete-form" method="POST" action="{{ LogFiles::route('loglens.delete', $fileId) }}">
                    @csrf
                    <button type="submit" class="ll-menu-item ll-menu-danger" data-confirm="ll-confirm-delete">
                        <svg class="ll-icon" aria-hidden="true"><use href="#ll-i-trash"></use></svg>
                        {{ __('loglens::ui.delete_file') }}
                    </button>
                </form>
            @endif
        </div>
    </details>
@endif
