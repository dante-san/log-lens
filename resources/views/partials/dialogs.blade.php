@if ($canClear && $hasFiles)
    <dialog class="ll-modal" id="ll-confirm-clear" aria-labelledby="ll-confirm-title" aria-describedby="ll-confirm-text">
        <form method="dialog" class="ll-modal-inner">
            <h2 id="ll-confirm-title">Empty this log file?</h2>
            <p id="ll-confirm-text">Every entry in <strong>{{ basename($currentFile) }}</strong> will be deleted. This can't be undone. Download the file first if you may need it.</p>
            <div class="ll-modal-actions">
                <button class="ll-btn" value="cancel" autofocus>Cancel</button>
                <button class="ll-btn ll-btn-danger" value="confirm">Empty file</button>
            </div>
        </form>
    </dialog>
@endif

<dialog class="ll-modal" id="ll-help" aria-labelledby="ll-help-title">
    <form method="dialog" class="ll-modal-inner">
        <h2 id="ll-help-title">Keyboard shortcuts</h2>
        <dl class="ll-shortcuts">
            <div><dt><kbd class="ll-kbd">/</kbd></dt><dd>Go to search</dd></div>
            <div><dt><kbd class="ll-kbd">j</kbd> <kbd class="ll-kbd">k</kbd></dt><dd>Next / previous entry</dd></div>
            <div><dt><kbd class="ll-kbd">Enter</kbd></dt><dd>Open entry</dd></div>
            <div><dt><kbd class="ll-kbd">Esc</kbd></dt><dd>Close</dd></div>
            <div><dt><kbd class="ll-kbd">[</kbd> <kbd class="ll-kbd">]</kbd></dt><dd>Newer / older page</dd></div>
            <div><dt><kbd class="ll-kbd">t</kbd></dt><dd>Switch light / dark</dd></div>
            <div><dt><kbd class="ll-kbd">?</kbd></dt><dd>Show this list</dd></div>
        </dl>
        <div class="ll-modal-actions">
            <button class="ll-btn ll-btn-primary" autofocus>Got it</button>
        </div>
    </form>
</dialog>
