@if (count($groups) > 0)
    <ol class="ll-groups" id="ll-entries" aria-label="{{ __('loglens::ui.groups_label') }}">
        @foreach ($groups as $group)
            @php
                try {
                    $lastSeen = $group['last'] === '' ? '' : \Carbon\Carbon::parse($group['last'])->diffForHumans();
                    $firstSeen = $group['first'] === '' ? '' : \Carbon\Carbon::parse($group['first'])->diffForHumans();
                } catch (\Throwable $e) {
                    $lastSeen = $group['last'];
                    $firstSeen = $group['first'];
                }
            @endphp
            <li class="ll-entry ll-level-{{ $group['level'] }}">
                <a class="ll-entry-link ll-group-link" href="{{ $ui->url(['view' => 'entries', 'group' => $group['hash'], 'page' => null]) }}">
                    <span class="ll-group-count" title="{{ trans_choice('loglens::ui.n_entries', $group['count'], ['n' => number_format($group['count'])]) }}">
                        {{ $group['count'] >= 10000 ? number_format($group['count'] / 1000, 0) . 'k' : number_format($group['count']) }}
                        <span class="ll-visually-hidden">{{ trans_choice('loglens::ui.entries_word', $group['count']) }}</span>
                    </span>
                    <span class="ll-badge ll-badge-{{ $group['level'] }}">{{ strtoupper($group['level']) }}</span>
                    <span class="ll-entry-body">
                        <span class="ll-entry-msg">{{ $ui->highlight($group['message']) }}</span>
                        @if ($lastSeen !== '' && $firstSeen !== '')
                            <span class="ll-entry-exc">{{ __('loglens::ui.seen', ['last' => $lastSeen, 'first' => $firstSeen]) }}</span>
                        @endif
                    </span>
                    <svg class="ll-icon ll-entry-more" aria-hidden="true"><use href="#ll-i-chevron-right"></use></svg>
                </a>
            </li>
        @endforeach
    </ol>
    @if ($groupCount > count($groups) || $otherGroups > 0)
        <p class="ll-list-note">
            {{ __('loglens::ui.groups_more', ['shown' => count($groups), 'total' => number_format($groupCount)]) }}
            @if ($otherGroups > 0) {{ __('loglens::ui.groups_other', ['n' => number_format($otherGroups)]) }} @endif
            {{ __('loglens::ui.groups_narrow') }}
        </p>
    @endif
@else
    @include('loglens::partials.empty')
@endif
