{{-- Our own calendar for From and To. The days are drawn by loglens.js; one pop-up serves both boxes. --}}
<dialog class="ll-modal ll-cal" id="ll-calendar" aria-labelledby="ll-cal-title" data-today="{{ now()->format('Y-m-d') }}">
    <form method="dialog">
        <h2 id="ll-cal-title" data-cal-title></h2>
        <div class="ll-cal-head">
            <button type="button" class="ll-icon-btn" data-cal-month="-1" aria-label="{{ __('loglens::ui.calendar.previous') }}">
                <svg class="ll-icon" aria-hidden="true"><use href="#ll-i-chevron-left"></use></svg>
            </button>
            <strong data-cal-name aria-live="polite"></strong>
            <button type="button" class="ll-icon-btn" data-cal-month="1" aria-label="{{ __('loglens::ui.calendar.next') }}">
                <svg class="ll-icon" aria-hidden="true"><use href="#ll-i-chevron-right"></use></svg>
            </button>
        </div>
        <table class="ll-cal-days" aria-label="{{ __('loglens::ui.calendar.days') }}">
            <thead><tr data-cal-week></tr></thead>
            <tbody data-cal-days></tbody>
        </table>
        <div class="ll-cal-time" role="group" aria-labelledby="ll-cal-time-label">
            <span id="ll-cal-time-label">{{ __('loglens::ui.calendar.time') }}</span>
            <input type="text" inputmode="numeric" maxlength="2" autocomplete="off" data-cal-hour aria-label="{{ __('loglens::ui.calendar.hour') }}">
            <b aria-hidden="true">:</b>
            <input type="text" inputmode="numeric" maxlength="2" autocomplete="off" data-cal-minute aria-label="{{ __('loglens::ui.calendar.minute') }}">
            <small>{{ __('loglens::ui.calendar.time_note') }}</small>
        </div>
        <div class="ll-modal-actions">
            <button type="button" class="ll-btn ll-cal-clear" data-cal-clear>{{ __('loglens::ui.calendar.clear') }}</button>
            <button type="button" class="ll-btn" data-cal-cancel>{{ __('loglens::ui.cancel') }}</button>
            <button class="ll-btn ll-btn-primary" value="set" data-cal-done>{{ __('loglens::ui.calendar.done') }}</button>
        </div>
    </form>
</dialog>
