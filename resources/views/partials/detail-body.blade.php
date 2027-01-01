@php
    use Laxmidhar\LogLens\Support\Editor;

    $jsonFlags = JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE;
    try {
        $relative = $entry['timestamp'] === '' ? '' : \Carbon\Carbon::parse($entry['timestamp'])->diffForHumans();
    } catch (\Throwable $e) {
        $relative = '';
    }
    $frames = $entry['frames'] ?? [];

    // Runs of vendor frames are folded together so your own code stands out.
    $blocks = [];
    foreach ($frames as $frame) {
        $last = array_key_last($blocks);
        if ($frame['vendor'] && $last !== null && $blocks[$last]['vendor']) {
            $blocks[$last]['frames'][] = $frame;
        } else {
            $blocks[] = ['vendor' => $frame['vendor'], 'frames' => [$frame]];
        }
    }
    $appFrames = count(array_filter($frames, fn ($f) => !$f['vendor']));
@endphp
<div class="ll-copy-source" hidden>
    <span data-field="timestamp">{{ $entry['timestamp'] }}</span>
    <span data-field="env">{{ $entry['env'] ?? '' }}</span>
    <span data-field="level">{{ $entry['level'] }}</span>
    <span data-field="group">{{ app(\Laxmidhar\LogLens\Services\LogParser::class)->groupHash($entry) }}</span>
</div>

<dl class="ll-meta">
    <div><dt>{{ __('loglens::ui.time') }}</dt><dd>{{ $entry['timestamp'] }} <span class="ll-muted">{{ $relative }}</span></dd></div>
    @if (!empty($entry['env']))
        <div><dt>{{ __('loglens::ui.environment') }}</dt><dd>{{ $entry['env'] }}</dd></div>
    @endif
    <div><dt>{{ __('loglens::ui.file') }}</dt><dd>{{ basename($currentFile) }}</dd></div>
</dl>

@if (!empty($entry['exception']))
    @php $excUrl = Editor::url($entry['exception']['file'], $entry['exception']['line']); @endphp
    <section class="ll-exception">
        <div class="ll-exception-class">{{ $entry['exception']['class'] }}</div>
        <div class="ll-exception-where">
            @if ($excUrl)
                <a class="ll-link" href="{{ $excUrl }}" title="{{ __('loglens::ui.open_in_editor') }}">{{ Editor::shortPath($entry['exception']['file']) }}:{{ $entry['exception']['line'] }}</a>
            @else
                {{ Editor::shortPath($entry['exception']['file']) }}:{{ $entry['exception']['line'] }}
            @endif
        </div>
    </section>
@endif

<section class="ll-detail-section">
    <div class="ll-section-head">
        <h3>{{ __('loglens::ui.message') }}</h3>
        @include('loglens::partials.copy-part', ['part' => 'text', 'label' => __('loglens::ui.message')])
    </div>
    <pre class="ll-code" data-field="text">{{ $entry['text'] ?? $entry['message'] }}</pre>
</section>

@if (!empty($entry['extra']))
    <section class="ll-detail-section">
        <div class="ll-section-head">
            <h3>{{ __('loglens::ui.details') }}</h3>
            @include('loglens::partials.copy-part', ['part' => 'extra', 'label' => __('loglens::ui.details')])
        </div>
        <pre class="ll-code" data-field="extra">{{ json_encode($entry['extra'], $jsonFlags) }}</pre>
    </section>
@endif

@if (count($frames) > 0)
    <section class="ll-detail-section">
        <div class="ll-section-head">
            <h3>{{ __('loglens::ui.stack_trace') }} <span class="ll-muted">· {{ trans_choice('loglens::ui.steps', count($frames), ['n' => count($frames)]) }}, {{ __('loglens::ui.in_your_code', ['n' => $appFrames]) }}</span></h3>
            @include('loglens::partials.copy-part', ['part' => 'trace', 'label' => __('loglens::ui.stack_trace')])
        </div>
        <ol class="ll-frames">
            @foreach ($blocks as $block)
                @if ($block['vendor'] && count($block['frames']) > 1)
                    <li class="ll-frame-fold">
                        <details>
                            <summary>{{ __('loglens::ui.vendor_steps', ['n' => count($block['frames'])]) }}</summary>
                            <ol class="ll-frames">
                                @foreach ($block['frames'] as $frame)
                                    @include('loglens::partials.frame', ['frame' => $frame])
                                @endforeach
                            </ol>
                        </details>
                    </li>
                @else
                    @foreach ($block['frames'] as $frame)
                        @include('loglens::partials.frame', ['frame' => $frame])
                    @endforeach
                @endif
            @endforeach
        </ol>
        <details class="ll-raw">
            <summary>{{ __('loglens::ui.plain_text') }}</summary>
            <pre class="ll-code ll-code-trace" data-field="trace">{{ $entry['trace'] }}</pre>
        </details>
    </section>
@elseif (!empty($entry['trace']))
    <section class="ll-detail-section">
        <div class="ll-section-head">
            <h3>{{ __('loglens::ui.more_lines') }}</h3>
            @include('loglens::partials.copy-part', ['part' => 'trace', 'label' => __('loglens::ui.more_lines')])
        </div>
        <pre class="ll-code ll-code-trace" data-field="trace">{{ $entry['trace'] }}</pre>
    </section>
@endif
