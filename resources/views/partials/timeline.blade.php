@php
    $buckets = $timeline['buckets'] ?? [];
    $max = max(1, (int) ($timeline['max'] ?? 0));
    $unitKey = (string) ($timeline['unit'] ?? 'hour');
    $unit = __('loglens::ui.units')[$unitKey] ?? $unitKey;
    $rangeFrom = $filters['from'] ?? '';
    $rangeTo = $filters['to'] ?? '';
@endphp
@if (count($buckets) > 1)
    <figure class="ll-timeline" aria-labelledby="ll-timeline-title">
        <figcaption class="ll-timeline-head">
            <span id="ll-timeline-title">{{ __('loglens::ui.per_unit', ['unit' => $unit]) }}</span>
            <span class="ll-timeline-legend" aria-hidden="true">
                <span><i class="ll-key ll-key-error"></i>{{ __('loglens::ui.errors') }}</span>
                <span><i class="ll-key ll-key-warning"></i>{{ __('loglens::ui.warnings') }}</span>
                <span><i class="ll-key ll-key-other"></i>{{ __('loglens::ui.other') }}</span>
            </span>
            @if ($rangeFrom !== '' || $rangeTo !== '')
                <a class="ll-link" href="{{ $ui->url(['from' => null, 'to' => null, 'page' => null]) }}">{{ __('loglens::ui.show_all_times') }}</a>
            @else
                <span class="ll-muted">{{ __('loglens::ui.click_bar') }}</span>
            @endif
        </figcaption>
        <ol class="ll-bars">
            @foreach ($buckets as $bucket)
                @php
                    $other = $bucket['total'] - $bucket['error'] - $bucket['warning'];
                    $selected = $rangeFrom === $bucket['from'] && $rangeTo === $bucket['to'];
                    $dim = ($rangeFrom !== '' || $rangeTo !== '') && !$selected;
                    $label = $bucket['label'] . ': ' . trans_choice('loglens::ui.n_entries', $bucket['total'], ['n' => number_format($bucket['total'])])
                        . ($bucket['error'] ? ', ' . trans_choice('loglens::ui.n_errors', $bucket['error'], ['n' => number_format($bucket['error'])]) : '')
                        . ($bucket['warning'] ? ', ' . trans_choice('loglens::ui.n_warnings', $bucket['warning'], ['n' => number_format($bucket['warning'])]) : '');
                @endphp
                <li class="ll-bar-slot">
                    <a class="ll-bar {{ $selected ? 'is-selected' : '' }} {{ $dim ? 'is-dim' : '' }}"
                        href="{{ $ui->url(['from' => $bucket['from'], 'to' => $bucket['to'], 'page' => null]) }}"
                        aria-label="{{ $label }}" title="{{ $label }}">
                        <span class="ll-bar-stack" style="height: {{ round($bucket['total'] / $max * 100, 2) }}%">
                            @if ($other > 0)<span class="ll-seg ll-seg-other" style="flex-grow: {{ $other }}"></span>@endif
                            @if ($bucket['warning'] > 0)<span class="ll-seg ll-seg-warning" style="flex-grow: {{ $bucket['warning'] }}"></span>@endif
                            @if ($bucket['error'] > 0)<span class="ll-seg ll-seg-error" style="flex-grow: {{ $bucket['error'] }}"></span>@endif
                        </span>
                    </a>
                </li>
            @endforeach
        </ol>
        <div class="ll-timeline-axis" aria-hidden="true">
            <span>{{ $buckets[0]['label'] }}</span>
            <span>{{ $buckets[count($buckets) - 1]['label'] }}</span>
        </div>
    </figure>
@endif
