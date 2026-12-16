@if ($totalPages > 1)
    <nav class="ll-pagination" aria-label="{{ __('loglens::ui.pages') }}">
        @if ($currentPage > 1)
            <a class="ll-page ll-page-step" href="{{ $ui->url(['page' => $currentPage - 1]) }}" rel="prev">
                <svg class="ll-icon" aria-hidden="true"><use href="#ll-i-chevron-left"></use></svg>
                <span>{{ __('loglens::ui.newer') }}</span>
            </a>
        @else
            <span class="ll-page ll-page-step" aria-disabled="true">
                <svg class="ll-icon" aria-hidden="true"><use href="#ll-i-chevron-left"></use></svg>
                <span>{{ __('loglens::ui.newer') }}</span>
            </span>
        @endif

        <ol class="ll-page-list">
            @foreach ($pages as $number)
                @if ($number === null)
                    <li><span class="ll-page-gap" aria-hidden="true">&hellip;</span></li>
                @elseif ($number === $currentPage)
                    <li><span class="ll-page" aria-current="page">{{ $number }}</span></li>
                @else
                    <li><a class="ll-page" href="{{ $ui->url(['page' => $number]) }}" aria-label="{{ __('loglens::ui.page_n', ['n' => $number]) }}">{{ $number }}</a></li>
                @endif
            @endforeach
        </ol>

        @if ($currentPage < $totalPages)
            <a class="ll-page ll-page-step" href="{{ $ui->url(['page' => $currentPage + 1]) }}" rel="next">
                <span>{{ __('loglens::ui.older') }}</span>
                <svg class="ll-icon" aria-hidden="true"><use href="#ll-i-chevron-right"></use></svg>
            </a>
        @else
            <span class="ll-page ll-page-step" aria-disabled="true">
                <span>{{ __('loglens::ui.older') }}</span>
                <svg class="ll-icon" aria-hidden="true"><use href="#ll-i-chevron-right"></use></svg>
            </span>
        @endif
    </nav>
@endif
