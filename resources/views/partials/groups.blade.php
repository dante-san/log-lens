@if (count($groups) > 0)
    <ol class="ll-groups" id="ll-entries" aria-label="Messages grouped, most frequent first">
        @foreach ($groups as $group)
            @php
                try {
                    $lastSeen = \Carbon\Carbon::parse($group['last'])->diffForHumans();
                    $firstSeen = \Carbon\Carbon::parse($group['first'])->diffForHumans();
                } catch (\Throwable $e) {
                    $lastSeen = $group['last'];
                    $firstSeen = $group['first'];
                }
            @endphp
            <li class="ll-entry ll-level-{{ $group['level'] }}">
                <a class="ll-entry-link ll-group-link" href="{{ $ui->url(['view' => 'entries', 'group' => $group['hash'], 'page' => null]) }}">
                    <span class="ll-group-count" title="{{ number_format($group['count']) }} entries">
                        {{ $group['count'] >= 10000 ? number_format($group['count'] / 1000, 0) . 'k' : number_format($group['count']) }}
                        <span class="ll-visually-hidden">entries</span>
                    </span>
                    <span class="ll-badge ll-badge-{{ $group['level'] }}">{{ strtoupper($group['level']) }}</span>
                    <span class="ll-entry-body">
                        <span class="ll-entry-msg">{{ $ui->highlight($group['message']) }}</span>
                        <span class="ll-entry-exc">Last seen {{ $lastSeen }} · first seen {{ $firstSeen }}</span>
                    </span>
                    <svg class="ll-icon ll-entry-more" aria-hidden="true"><use href="#ll-i-chevron-right"></use></svg>
                </a>
            </li>
        @endforeach
    </ol>
    @if ($groupCount > count($groups) || $otherGroups > 0)
        <p class="ll-list-note">
            Showing the {{ count($groups) }} most frequent of {{ number_format($groupCount) }} messages.
            @if ($otherGroups > 0) {{ number_format($otherGroups) }} more entries were not grouped. @endif
            Add a search or level filter to narrow them down.
        </p>
    @endif
@else
    @include('loglens::partials.empty')
@endif
