{{-- Fills in the search box for people who don't know its rules, and shows what they are. --}}
@php $code = fn (string $text) => '<code>' . e($text) . '</code>'; @endphp
<dialog class="ll-modal ll-ask" id="ll-search-help" aria-labelledby="ll-search-help-title">
    <form method="dialog" class="ll-modal-inner">
        <h2 id="ll-search-help-title">{{ __('loglens::ui.search_help') }}</h2>
        <p>{{ __('loglens::ui.search_where') }}</p>

        <div class="ll-rows-switch ll-ask-switch" role="group" aria-label="{{ __('loglens::ui.search_by') }}">
            <button type="button" data-ask-mode="words" aria-pressed="true">{{ __('loglens::ui.search_by_words') }}</button>
            <button type="button" data-ask-mode="pattern" aria-pressed="false">{{ __('loglens::ui.search_by_pattern') }}</button>
        </div>

        <div class="ll-ask-fields" data-ask-panel="words">
            @foreach (['all' => 'payment failed', 'exact' => 'card declined', 'without' => 'retry'] as $name => $example)
                <div class="ll-field">
                    <label for="ll-ask-{{ $name }}">{{ __('loglens::ui.ask.' . $name) }}</label>
                    <input type="text" id="ll-ask-{{ $name }}" data-ask="{{ $name }}" autocomplete="off" spellcheck="false"
                        aria-describedby="ll-ask-{{ $name }}-note">
                    <p id="ll-ask-{{ $name }}-note">{!! __('loglens::ui.ask.' . $name . '_note', ['example' => $code($example)]) !!}</p>
                </div>
            @endforeach
        </div>

        <div class="ll-ask-fields" data-ask-panel="pattern" hidden>
            <div class="ll-field">
                <label for="ll-ask-pattern">{{ __('loglens::ui.ask.pattern') }}</label>
                <input type="text" id="ll-ask-pattern" data-ask="pattern" autocomplete="off" spellcheck="false"
                    aria-describedby="ll-ask-pattern-note">
                <p id="ll-ask-pattern-note">{!! __('loglens::ui.ask.pattern_note', ['either' => $code('timeout|refused'), 'number' => $code('order \d+')]) !!}</p>
            </div>
        </div>

        <div class="ll-ask-result" data-ask-result hidden>
            <span>{{ __('loglens::ui.ask.result') }}</span>
            <code data-ask-text></code>
            <p>{!! __('loglens::ui.ask.result_note', ['quotes' => $code('" "'), 'minus' => $code('-')]) !!}</p>
        </div>

        <div class="ll-modal-actions">
            <button type="button" class="ll-btn" data-ask-cancel>{{ __('loglens::ui.cancel') }}</button>
            <button class="ll-btn ll-btn-primary" value="search">{{ __('loglens::ui.search') }}</button>
        </div>
    </form>
</dialog>
