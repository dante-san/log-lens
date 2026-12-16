/* Log Lens 1.1 — no dependencies. Served by the package at {prefix}/_assets/loglens.js */
(function () {
    'use strict';

    var config = {};
    try {
        config = JSON.parse(document.getElementById('ll-config').textContent || '{}');
    } catch (e) {}

    var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
    var drawer = document.getElementById('ll-detail');
    var currentOffset = null;
    var lastTrigger = null;

    function $(selector, root) { return (root || document).querySelector(selector); }
    function $all(selector, root) { return Array.prototype.slice.call((root || document).querySelectorAll(selector)); }

    function isTyping(target) {
        if (!target) return false;
        var tag = target.tagName;
        return tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT' || target.isContentEditable;
    }

    function anyDialogOpen() {
        return $all('dialog[open]').length > 0;
    }

    // ---------- Toasts ----------

    function toast(message, type) {
        var box = document.getElementById('ll-toasts');
        if (!box) return;
        var el = document.createElement('div');
        el.className = 'll-toast' + (type === 'error' ? ' ll-toast-error' : '');
        el.textContent = message;
        box.appendChild(el);
        setTimeout(function () { el.remove(); }, type === 'error' ? 6000 : 3500);
    }

    // ---------- Theme ----------

    function labelThemeButton(theme) {
        var btn = $('[data-theme-toggle]');
        if (!btn) return;
        var label = theme === 'dark' ? 'Switch to light theme' : 'Switch to dark theme';
        btn.setAttribute('aria-label', label);
        btn.setAttribute('title', label + ' (t)');
    }

    function setTheme(theme) {
        document.documentElement.setAttribute('data-theme', theme);
        try { localStorage.setItem('loglens-theme', theme); } catch (e) {}
        labelThemeButton(theme);
    }

    function toggleTheme() {
        setTheme(document.documentElement.getAttribute('data-theme') === 'dark' ? 'light' : 'dark');
    }

    // ---------- Entries list ----------

    function entryLinks() {
        return $all('.ll-entry-link');
    }

    function linkForOffset(offset) {
        return $('.ll-entry-link[data-offset="' + offset + '"]');
    }

    function markCurrent(offset) {
        entryLinks().forEach(function (link) {
            link.classList.toggle('is-current', String(link.dataset.offset) === String(offset));
        });
    }

    function moveFocus(step) {
        var links = entryLinks();
        if (!links.length) return;
        var index = links.indexOf(document.activeElement);
        var next = index === -1 ? (step > 0 ? 0 : links.length - 1) : Math.min(links.length - 1, Math.max(0, index + step));
        links[next].focus();
        links[next].scrollIntoView({ block: 'nearest' });
    }

    // ---------- Detail drawer ----------

    function urlWithEntry(offset) {
        var url = new URL(window.location.href);
        if (offset === null) {
            url.searchParams.delete('entry');
        } else {
            url.searchParams.set('entry', offset);
        }
        return url.toString();
    }

    function setField(name, value) {
        $all('[data-field="' + name + '"]', drawer).forEach(function (el) { el.textContent = value == null ? '' : String(value); });
    }

    function showSection(name, visible) {
        var el = $('[data-section="' + name + '"]', drawer);
        if (el) el.hidden = !visible;
    }

    function fillDrawer(entry) {
        var level = String(entry.level || '').toLowerCase();
        var badge = $('[data-field="level"]', drawer);
        badge.className = 'll-badge ll-badge-' + level;
        badge.textContent = entry.level || '';

        setField('timestamp', entry.timestamp);
        setField('relative', entry.relative || '');
        setField('env', entry.env || '');
        showSection('env', !!entry.env);

        setField('text', entry.text != null ? entry.text : entry.message);

        var exception = entry.exception;
        showSection('exception', !!exception);
        if (exception) {
            setField('exception.class', exception.class);
            setField('exception.file', exception.file);
            setField('exception.line', exception.line);
        }

        var hasExtra = entry.extra && typeof entry.extra === 'object' && Object.keys(entry.extra).length > 0;
        setField('extra', hasExtra ? JSON.stringify(entry.extra, null, 2) : '');
        showSection('extra', hasExtra);

        setField('trace', entry.trace || '');
        showSection('trace', !!entry.trace);
        showSection('error', false);

        var body = $('[data-detail-body]', drawer);
        if (body) body.scrollTop = 0;
    }

    function updateStepButtons() {
        var links = entryLinks();
        var link = linkForOffset(currentOffset);
        var index = links.indexOf(link);
        $all('[data-step]', drawer).forEach(function (btn) {
            var step = parseInt(btn.dataset.step, 10);
            btn.disabled = index === -1 || index + step < 0 || index + step >= links.length;
        });
    }

    function openDrawer(offset, trigger) {
        if (!drawer || !config.entryUrl) return;
        currentOffset = String(offset);
        if (trigger) lastTrigger = trigger;

        var body = $('[data-detail-body]', drawer);
        body.setAttribute('aria-busy', 'true');
        if (!drawer.open) drawer.showModal();

        markCurrent(currentOffset);
        updateStepButtons();
        history.replaceState(null, '', urlWithEntry(currentOffset));

        var url = config.entryUrl + '?file=' + encodeURIComponent(config.file) + '&offset=' + encodeURIComponent(currentOffset);
        fetch(url, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
            .then(function (response) {
                return response.json().then(function (data) { return { ok: response.ok, data: data }; });
            })
            .then(function (result) {
                if (String(offset) !== currentOffset) return; // a newer request replaced this one
                if (!result.ok || !result.data.entry) {
                    throw new Error((result.data && result.data.message) || 'This entry could not be loaded.');
                }
                fillDrawer(result.data.entry);
            })
            .catch(function (error) {
                var el = $('[data-section="error"]', drawer);
                el.textContent = error.message || 'This entry could not be loaded. Check your connection and try again.';
                el.hidden = false;
            })
            .finally(function () {
                body.removeAttribute('aria-busy');
            });
    }

    function stepDrawer(step) {
        var links = entryLinks();
        var index = links.indexOf(linkForOffset(currentOffset));
        var next = links[index + step];
        if (next) {
            lastTrigger = next;
            next.scrollIntoView({ block: 'nearest' });
            openDrawer(next.dataset.offset);
        }
    }

    function entryAsText() {
        var get = function (name) {
            var el = $('[data-field="' + name + '"]', drawer);
            return el ? el.textContent : '';
        };
        var parts = [
            '[' + get('timestamp') + '] ' + (get('env') ? get('env') + '.' : '') + get('level') + ': ' + get('text'),
        ];
        if (get('extra')) parts.push(get('extra'));
        if (get('trace')) parts.push(get('trace'));
        return parts.join('\n');
    }

    function copy(text, done) {
        var fallback = function () {
            var area = document.createElement('textarea');
            area.value = text;
            area.setAttribute('readonly', '');
            area.style.position = 'fixed';
            area.style.opacity = '0';
            (drawer && drawer.open ? drawer : document.body).appendChild(area);
            area.select();
            try { document.execCommand('copy'); toast(done); } catch (e) { toast('Copy did not work in this browser.', 'error'); }
            area.remove();
        };
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(text).then(function () { toast(done); }, fallback);
        } else {
            fallback();
        }
    }

    // ---------- Upload ----------

    function upload(input) {
        var file = input.files && input.files[0];
        if (!file) return;

        var maxKb = parseInt(input.dataset.maxKb || '0', 10);
        if (maxKb && file.size > maxKb * 1024) {
            toast('That file is too big. The limit is ' + Math.round(maxKb / 1024 * 10) / 10 + ' MB.', 'error');
            input.value = '';
            return;
        }

        var form = input.form;
        var label = $('label[for="' + input.id + '"]', form);
        if (label) label.setAttribute('aria-busy', 'true');
        toast('Uploading ' + file.name + '…');

        fetch(form.action, {
            method: 'POST',
            body: new FormData(form),
            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
            credentials: 'same-origin',
        })
            .then(function (response) {
                return response.json().catch(function () { return {}; }).then(function (data) { return { ok: response.ok, data: data }; });
            })
            .then(function (result) {
                if (result.ok && result.data.filename) {
                    window.location.href = config.indexUrl + '?file=' + encodeURIComponent(result.data.filename);
                    return;
                }
                var errors = result.data.errors && result.data.errors.logFile;
                toast((errors && errors[0]) || result.data.message || 'The file could not be uploaded.', 'error');
            })
            .catch(function () {
                toast('The file could not be uploaded. Check your connection and try again.', 'error');
            })
            .finally(function () {
                if (label) label.removeAttribute('aria-busy');
                input.value = '';
            });
    }

    // ---------- Wire up ----------

    document.addEventListener('click', function (event) {
        var target = event.target;

        var link = target.closest('.ll-entry-link');
        if (link && !event.ctrlKey && !event.metaKey && !event.shiftKey && !event.altKey && event.button === 0) {
            event.preventDefault();
            openDrawer(link.dataset.offset, link);
            return;
        }

        if (target.closest('[data-theme-toggle]')) { toggleTheme(); return; }

        if (target.closest('[data-open-help]')) { $('#ll-help').showModal(); return; }

        var dismiss = target.closest('[data-dismiss]');
        if (dismiss) { dismiss.closest('[data-dismissible]').remove(); return; }

        var step = target.closest('[data-step]');
        if (step) { stepDrawer(parseInt(step.dataset.step, 10)); return; }

        if (target.closest('[data-copy-entry]')) { copy(entryAsText(), 'Entry copied'); return; }

        if (target.closest('[data-copy-link]')) { copy(window.location.href, 'Link copied'); return; }

        var clear = target.closest('[data-confirm-clear]');
        if (clear) {
            event.preventDefault();
            var dialog = $('#ll-confirm-clear');
            dialog.returnValue = '';
            dialog.showModal();
        }
    });

    var confirmDialog = $('#ll-confirm-clear');
    if (confirmDialog) {
        confirmDialog.addEventListener('close', function () {
            if (confirmDialog.returnValue === 'confirm') {
                var btn = $('[data-confirm-clear]');
                if (btn) btn.setAttribute('aria-busy', 'true');
                $('#ll-clear-form').submit();
            }
        });
    }

    if (drawer) {
        drawer.addEventListener('close', function () {
            history.replaceState(null, '', urlWithEntry(null));
            markCurrent(null);
            var back = lastTrigger || linkForOffset(currentOffset);
            currentOffset = null;
            if (back) back.focus();
        });

        // Click on the dark area outside the panel closes it.
        drawer.addEventListener('click', function (event) {
            if (event.target === drawer) drawer.close();
        });

        if (drawer.hasAttribute('data-open-on-load')) {
            currentOffset = drawer.dataset.offset;
            lastTrigger = linkForOffset(currentOffset);
            drawer.showModal();
            markCurrent(currentOffset);
            updateStepButtons();
            if (lastTrigger) lastTrigger.scrollIntoView({ block: 'center' });
        }
    }

    // Leave empty fields out of the address so links stay short.
    var filters = document.getElementById('ll-filters');
    function submitFilters() {
        $all('input, select', filters).forEach(function (field) {
            if (field.name && !field.disabled && field.value === '') {
                field.disabled = true;
                field.dataset.llSkipped = '1';
            }
        });
        filters.submit();
    }
    if (filters) {
        filters.addEventListener('submit', function (event) {
            event.preventDefault();
            submitFilters();
        });
        // Turn skipped fields back on when the page comes back from the back/forward cache.
        window.addEventListener('pageshow', function () {
            $all('[data-ll-skipped]', filters).forEach(function (field) {
                field.disabled = false;
                delete field.dataset.llSkipped;
            });
        });
    }

    $all('[data-autosubmit]').forEach(function (field) {
        field.addEventListener('change', submitFilters);
    });

    var uploadInput = document.getElementById('ll-upload-input');
    if (uploadInput) {
        uploadInput.addEventListener('change', function () { upload(uploadInput); });
        var uploadLabel = $('label[for="ll-upload-input"]');
        if (uploadLabel) {
            uploadLabel.setAttribute('tabindex', '0');
            uploadLabel.setAttribute('role', 'button');
            uploadLabel.addEventListener('keydown', function (event) {
                if (event.key === 'Enter' || event.key === ' ') {
                    event.preventDefault();
                    uploadInput.click();
                }
            });
        }
    }

    document.addEventListener('keydown', function (event) {
        if (event.ctrlKey || event.metaKey || event.altKey) return;
        if (isTyping(event.target)) {
            if (event.key === 'Escape' && event.target.id === 'll-search') event.target.blur();
            return;
        }

        var drawerOpen = drawer && drawer.open;
        if (anyDialogOpen() && !drawerOpen) return;

        switch (event.key) {
            case '/':
                if (drawerOpen) return;
                event.preventDefault();
                var search = document.getElementById('ll-search');
                if (search) { search.focus(); search.select(); }
                break;
            case 'j':
                event.preventDefault();
                drawerOpen ? stepDrawer(1) : moveFocus(1);
                break;
            case 'k':
                event.preventDefault();
                drawerOpen ? stepDrawer(-1) : moveFocus(-1);
                break;
            case '[':
            case ']':
                if (drawerOpen) return;
                var pageLink = $('.ll-pagination a[rel="' + (event.key === '[' ? 'prev' : 'next') + '"]');
                if (pageLink) window.location.href = pageLink.href;
                break;
            case 't':
                toggleTheme();
                break;
            case '?':
                if (drawerOpen) return;
                event.preventDefault();
                $('#ll-help').showModal();
                break;
        }
    });

    labelThemeButton(document.documentElement.getAttribute('data-theme') || 'dark');
})();
