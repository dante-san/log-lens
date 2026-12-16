@php
    $frameUrl = \Laxmidhar\LogLens\Support\Editor::url($frame['file'], $frame['line']);
    $where = $frame['file'] !== null
        ? \Laxmidhar\LogLens\Support\Editor::shortPath($frame['file']) . ':' . $frame['line']
        : null;
@endphp
<li class="ll-frame {{ $frame['vendor'] ? 'is-vendor' : 'is-app' }}">
    <span class="ll-frame-no">{{ $frame['number'] }}</span>
    <span class="ll-frame-body">
        <span class="ll-frame-call">{{ $frame['call'] !== '' ? $frame['call'] : '{main}' }}</span>
        @if ($where)
            @if ($frameUrl)
                <a class="ll-frame-file" href="{{ $frameUrl }}" title="Open in your editor">{{ $where }}</a>
            @else
                <span class="ll-frame-file">{{ $where }}</span>
            @endif
        @endif
    </span>
</li>
