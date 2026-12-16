@php
    $frameUrl = \Laxmidhar\LogLens\Support\Editor::url($frame['file'], $frame['line']);
    $where = $frame['file'] !== null && $frame['file'] !== ''
        ? \Laxmidhar\LogLens\Support\Editor::shortPath($frame['file']) . ($frame['line'] ? ':' . $frame['line'] : '')
        : null;
    $call = $frame['call'] !== '' ? $frame['call'] : ($where === null ? '{main}' : null);
@endphp
<li class="ll-frame {{ $frame['vendor'] ? 'is-vendor' : 'is-app' }}">
    <span class="ll-frame-no">{{ $frame['number'] }}</span>
    <span class="ll-frame-body">
        @if ($call !== null)
            <span class="ll-frame-call">{{ $call }}</span>
        @endif
        @if ($where)
            @if ($frameUrl)
                <a class="ll-frame-file" href="{{ $frameUrl }}" title="{{ __('loglens::ui.open_in_editor') }}">{{ $where }}</a>
            @else
                <span class="ll-frame-file">{{ $where }}</span>
            @endif
        @endif
    </span>
</li>
