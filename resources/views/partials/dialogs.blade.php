@if ($canClear && $hasFiles)
    <dialog class="ll-modal" id="ll-confirm-clear" aria-labelledby="ll-confirm-clear-title" aria-describedby="ll-confirm-clear-text"
        data-form="ll-clear-form">
        <form method="dialog" class="ll-modal-inner">
            <h2 id="ll-confirm-clear-title">Empty this log file?</h2>
            <p id="ll-confirm-clear-text">Every entry in <strong>{{ basename($currentFile) }}</strong> will be deleted. The file itself stays. This can't be undone, so download it first if you may need it.</p>
            <div class="ll-modal-actions">
                <button class="ll-btn" value="cancel" autofocus>Cancel</button>
                <button class="ll-btn ll-btn-danger" value="confirm">Empty file</button>
            </div>
        </form>
    </dialog>
@endif

@if (($canDelete ?? false) && $hasFiles)
    <dialog class="ll-modal" id="ll-confirm-delete" aria-labelledby="ll-confirm-delete-title" aria-describedby="ll-confirm-delete-text"
        data-form="ll-delete-form">
        <form method="dialog" class="ll-modal-inner">
            <h2 id="ll-confirm-delete-title">Delete this log file?</h2>
            <p id="ll-confirm-delete-text"><strong>{{ basename($currentFile) }}</strong> will be removed from <code>storage/logs</code>. This can't be undone, so download it first if you may need it.</p>
            <div class="ll-modal-actions">
                <button class="ll-btn" value="cancel" autofocus>Cancel</button>
                <button class="ll-btn ll-btn-danger" value="confirm">Delete file</button>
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
            <div><dt><kbd class="ll-kbd">g</kbd></dt><dd>Switch between all entries and grouped</dd></div>
            <div><dt><kbd class="ll-kbd">l</kbd></dt><dd>Turn Live on or off</dd></div>
            <div><dt><kbd class="ll-kbd">t</kbd></dt><dd>Switch light / dark</dd></div>
            <div><dt><kbd class="ll-kbd">?</kbd></dt><dd>Show this list</dd></div>
        </dl>
        <div class="ll-modal-actions">
            <button class="ll-btn ll-btn-primary" autofocus>Got it</button>
        </div>
    </form>
</dialog>
