@php
    $buckets = $timeline['buckets'] ?? [];
    $max = max(1, (int) ($timeline['max'] ?? 0));
    $unitWord = (string) ($timeline['unit'] ?? 'hour');
    $rangeFrom = $filters['from'] ?? '';
    $rangeTo = $filters['to'] ?? '';
@endphp
@if (count($buckets) > 1)
    <figure class="ll-timeline" aria-labelledby="ll-timeline-title">
        <figcaption class="ll-timeline-head">
            <span id="ll-timeline-title">Entries per {{ $unitWord }}</span>
            <span class="ll-timeline-legend" aria-hidden="true">
                <span><i class="ll-key ll-key-error"></i>Errors</span>
                <span><i class="ll-key ll-key-warning"></i>Warnings</span>
                <span><i class="ll-key ll-key-other"></i>Other</span>
            </span>
            @if ($rangeFrom !== '' || $rangeTo !== '')
                <a class="ll-link" href="{{ $ui->url(['from' => null, 'to' => null, 'page' => null]) }}">Show all times</a>
            @else
                <span class="ll-muted">Click a bar to see only that time</span>
            @endif
        </figcaption>
        <ol class="ll-bars">
            @foreach ($buckets as $bucket)
                @php
                    $other = $bucket['total'] - $bucket['error'] - $bucket['warning'];
                    $selected = $rangeFrom === $bucket['from'] && $rangeTo === $bucket['to'];
                    $dim = ($rangeFrom !== '' || $rangeTo !== '') && !$selected;
                    $label = $bucket['label'] . ': ' . number_format($bucket['total']) . ' ' . ($bucket['total'] === 1 ? 'entry' : 'entries')
                        . ($bucket['error'] ? ', ' . number_format($bucket['error']) . ' errors' : '')
                        . ($bucket['warning'] ? ', ' . number_format($bucket['warning']) . ' warnings' : '');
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
