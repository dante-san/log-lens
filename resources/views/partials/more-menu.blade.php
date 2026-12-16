@php
    $showMenu = $hasFiles && ($hasFilters || $canClear || $canDelete) || $canUpload;
@endphp
@if ($showMenu)
    <details class="ll-menu" data-menu>
        <summary class="ll-btn" aria-label="More actions">
            <svg class="ll-icon" aria-hidden="true"><use href="#ll-i-more"></use></svg>
            <span>More</span>
        </summary>
        <div class="ll-menu-list">
            @if ($hasFiles && $hasFilters)
                <a class="ll-menu-item" href="{{ route('loglens.download', ['file' => $fileName] + array_diff_key($ui->query(), array_flip(['file', 'page', 'view']))) }}">
                    <svg class="ll-icon" aria-hidden="true"><use href="#ll-i-download"></use></svg>
                    Download these results
                </a>
            @endif
            @if ($canUpload)
                <form class="ll-upload" id="ll-upload-form" method="POST" action="{{ route('loglens.upload') }}"
                    enctype="multipart/form-data">
                    @csrf
                    <label class="ll-menu-item" for="ll-upload-input">
                        <svg class="ll-icon" aria-hidden="true"><use href="#ll-i-upload"></use></svg>
                        Upload a log file
                    </label>
                    <input class="ll-visually-hidden" type="file" id="ll-upload-input" name="logFile"
                        accept=".log,.txt" data-max-kb="{{ $uploadMaxKb }}">
                    <noscript><button class="ll-btn" type="submit">Send file</button></noscript>
                </form>
            @endif
            @if ($hasFiles && ($canClear || $canDelete))
                <hr class="ll-menu-sep">
            @endif
            @if ($canClear && $hasFiles)
                <form id="ll-clear-form" method="POST" action="{{ route('loglens.clear', ['file' => $fileName]) }}">
                    @csrf
                    <button type="submit" class="ll-menu-item ll-menu-danger" data-confirm="ll-confirm-clear">
                        <svg class="ll-icon" aria-hidden="true"><use href="#ll-i-eraser"></use></svg>
                        Empty file
                    </button>
                </form>
            @endif
            @if ($canDelete && $hasFiles)
                <form id="ll-delete-form" method="POST" action="{{ route('loglens.delete', ['file' => $fileName]) }}">
                    @csrf
                    <button type="submit" class="ll-menu-item ll-menu-danger" data-confirm="ll-confirm-delete">
                        <svg class="ll-icon" aria-hidden="true"><use href="#ll-i-trash"></use></svg>
                        Delete file
                    </button>
                </form>
            @endif
        </div>
    </details>
@endif
