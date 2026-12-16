@php
    $jsonFlags = JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;
    $detailLevel = $entry ? strtolower($entry['level']) : '';
    $detailRelative = '';
    if ($entry) {
        try {
            $detailRelative = \Carbon\Carbon::parse($entry['timestamp'])->diffForHumans();
        } catch (\Throwable $e) {
        }
    }
@endphp
<dialog class="ll-drawer" id="ll-detail" aria-labelledby="ll-detail-title"
    @if ($entry) data-open-on-load data-offset="{{ $entry['offset'] }}" @endif>
    <div class="ll-drawer-inner">
        <div class="ll-drawer-head">
            <div class="ll-drawer-title">
                <span class="ll-badge {{ $entry ? 'll-badge-' . $detailLevel : '' }}" data-field="level">{{ $entry['level'] ?? '' }}</span>
                <h2 id="ll-detail-title">Log entry</h2>
            </div>
            <div class="ll-drawer-tools">
                <button type="button" class="ll-icon-btn" data-step="-1" aria-label="Newer entry" title="Newer entry (k)">
                    <svg class="ll-icon" aria-hidden="true"><use href="#ll-i-chevron-up"></use></svg>
                </button>
                <button type="button" class="ll-icon-btn" data-step="1" aria-label="Older entry" title="Older entry (j)">
                    <svg class="ll-icon" aria-hidden="true"><use href="#ll-i-chevron-down"></use></svg>
                </button>
                <form method="dialog">
                    <button class="ll-icon-btn" aria-label="Close" title="Close (Esc)" data-close-detail>
                        <svg class="ll-icon" aria-hidden="true"><use href="#ll-i-x"></use></svg>
                    </button>
                </form>
            </div>
        </div>

        <div class="ll-drawer-body" data-detail-body>
            <dl class="ll-meta">
                <div><dt>Time</dt><dd><span data-field="timestamp">{{ $entry['timestamp'] ?? '' }}</span>
                    <span class="ll-muted" data-field="relative">{{ $detailRelative }}</span></dd></div>
                <div data-section="env" @if (!$entry || empty($entry['env'])) hidden @endif>
                    <dt>Environment</dt><dd data-field="env">{{ $entry['env'] ?? '' }}</dd></div>
                <div><dt>File</dt><dd>{{ basename($currentFile) }}</dd></div>
            </dl>

            <section class="ll-exception" data-section="exception" @if (empty($entry['exception'])) hidden @endif>
                <div class="ll-exception-class" data-field="exception.class">{{ $entry['exception']['class'] ?? '' }}</div>
                <div class="ll-exception-where">
                    <span data-field="exception.file">{{ $entry['exception']['file'] ?? '' }}</span>:<span data-field="exception.line">{{ $entry['exception']['line'] ?? '' }}</span>
                </div>
            </section>

            <section class="ll-detail-section">
                <h3>Message</h3>
                <pre class="ll-code" data-field="text">{{ $entry['text'] ?? '' }}</pre>
            </section>

            <section class="ll-detail-section" data-section="extra" @if (empty($entry['extra'])) hidden @endif>
                <h3>Details</h3>
                <pre class="ll-code" data-field="extra">{{ !empty($entry['extra']) ? json_encode($entry['extra'], $jsonFlags) : '' }}</pre>
            </section>

            <section class="ll-detail-section" data-section="trace" @if (empty($entry['trace'])) hidden @endif>
                <h3>Stack trace</h3>
                <pre class="ll-code ll-code-trace" data-field="trace">{{ $entry['trace'] ?? '' }}</pre>
            </section>

            <p class="ll-detail-error" data-section="error" hidden></p>
        </div>

        <div class="ll-drawer-foot">
            <button type="button" class="ll-btn" data-copy-link>
                <svg class="ll-icon" aria-hidden="true"><use href="#ll-i-link"></use></svg>
                <span>Copy link</span>
            </button>
            <button type="button" class="ll-btn ll-btn-primary" data-copy-entry>
                <svg class="ll-icon" aria-hidden="true"><use href="#ll-i-copy"></use></svg>
                <span>Copy entry</span>
            </button>
        </div>
    </div>
</dialog>
