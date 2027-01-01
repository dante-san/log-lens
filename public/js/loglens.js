/* Log Lens 1.5.2 — no dependencies. Served by the package at {prefix}/_assets/loglens.js */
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

    // Text from lang/en/ui.php (js), with :placeholders filled in.
    function t(key, values, fallback) {
        var text = (config.text && config.text[key]) || fallback || key;
        Object.keys(values || {}).forEach(function (name) { text = text.split(':' + name).join(String(values[name])); });
        return text;
    }

    function $(selector, root) { return (root || document).querySelector(selector); }
    function $all(selector, root) { return Array.prototype.slice.call((root || document).querySelectorAll(selector)); }

    function isTyping(target) {
        if (!target) return false;
        var tag = target.tagName;
        return tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT' || target.isContentEditable;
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
        var label = theme === 'dark' ? t('theme_light', null, 'Switch to light theme') : t('theme_dark', null, 'Switch to dark theme');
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
        return $all('.ll-entry-link[data-offset]');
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

    // The panel body is rendered by the server (escaped there) and dropped in as-is.
    function fillDrawer(data) {
        var level = String(data.entry.level || '').toLowerCase();
        var badge = $('[data-head-level]', drawer);
        badge.className = 'll-badge ll-badge-' + level;
        badge.textContent = data.entry.level || '';

        var body = $('[data-detail-body]', drawer);
        body.innerHTML = data.html;
        body.scrollTop = 0;
    }

    function showDrawerError(message) {
        var body = $('[data-detail-body]', drawer);
        var p = document.createElement('p');
        p.className = 'll-detail-error';
        p.setAttribute('role', 'alert');
        p.textContent = message;
        body.innerHTML = '';
        body.appendChild(p);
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

    // On wide screens the panel sits beside the list instead of covering it.
    var wide = window.matchMedia('(min-width: 1180px)');

    function isDocked() {
        return !!drawer && drawer.open && document.documentElement.classList.contains('ll-docked');
    }

    function showDrawer() {
        if (drawer.open) return;
        if (wide.matches) {
            var topbar = $('.ll-topbar');
            document.documentElement.style.setProperty('--topbar-h', (topbar ? topbar.offsetHeight : 0) + 'px');
            document.documentElement.classList.add('ll-docked');
            drawer.show();
        } else {
            drawer.showModal();
        }
    }

    function openDrawer(offset, trigger) {
        if (!drawer || !config.entryUrl) return;
        currentOffset = String(offset);
        if (trigger) lastTrigger = trigger;

        var body = $('[data-detail-body]', drawer);
        body.setAttribute('aria-busy', 'true');
        showDrawer();
        // Keep the keyboard on the list so j / k keep working.
        var row = linkForOffset(currentOffset);
        if (isDocked() && row && document.activeElement !== row) row.focus({ preventScroll: true });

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
                    throw new Error((result.data && result.data.message) || t('entry_failed'));
                }
                fillDrawer(result.data);
            })
            .catch(function (error) {
                if (String(offset) !== currentOffset) return;
                showDrawerError(error.message || t('entry_failed'));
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
            if (isDocked()) next.focus({ preventScroll: true });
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
            try { document.execCommand('copy'); toast(done); } catch (e) { toast(t('copy_failed'), 'error'); }
            area.remove();
        };
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(text).then(function () { toast(done); }, fallback);
        } else {
            fallback();
        }
    }

    // Leave every entry like the open one out of the list. The address keeps the choice, so it can be shared.
    function hideLike() {
        var field = $('[data-field="group"]', drawer);
        if (!field || !field.textContent) return;
        var hash = field.textContent;
        var url = new URL(window.location.href);
        var hidden = (url.searchParams.get('hide') || '').split(',').filter(function (h) { return h && h !== hash; });
        url.searchParams.set('hide', hidden.concat(hash).slice(-20).join(','));
        url.searchParams.delete('entry');
        url.searchParams.delete('page');
        if (url.searchParams.get('group') === hash) url.searchParams.delete('group');
        startLoading();
        window.location.href = url.toString();
    }

    // ---------- Upload ----------

    function upload(input) {
        var file = input.files && input.files[0];
        if (!file) return;

        var maxKb = parseInt(input.dataset.maxKb || '0', 10);
        if (maxKb && file.size > maxKb * 1024) {
            toast(t('too_big', { size: Math.round(maxKb / 1024 * 10) / 10 }), 'error');
            input.value = '';
            return;
        }

        var form = input.form;
        var label = $('label[for="' + input.id + '"]', form);
        if (label) label.setAttribute('aria-busy', 'true');
        toast(t('uploading', { name: file.name }));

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
                toast((errors && errors[0]) || result.data.message || t('upload_failed'), 'error');
            })
            .catch(function () {
                toast(t('upload_offline'), 'error');
            })
            .finally(function () {
                if (label) label.removeAttribute('aria-busy');
                input.value = '';
            });
    }

    // ---------- Wire up ----------

    document.addEventListener('click', function (event) {
        var target = event.target;

        // Close an open "More" menu when clicking anywhere else.
        $all('details[data-menu][open]').forEach(function (menu) {
            if (!menu.contains(target)) menu.open = false;
        });

        var link = target.closest('.ll-entry-link[data-offset]');
        if (link && !event.ctrlKey && !event.metaKey && !event.shiftKey && !event.altKey && event.button === 0) {
            event.preventDefault();
            openDrawer(link.dataset.offset, link);
            return;
        }

        if (target.closest('[data-theme-toggle]')) { toggleTheme(); return; }

        if (target.closest('[data-open-help]')) { $('#ll-help').showModal(); return; }

        var timeBtn = target.closest('[data-open-calendar]');
        if (timeBtn) { openCalendar(timeBtn); return; }

        if (target.closest('[data-open-search-help]')) { openSearchHelp(); return; }

        var dismiss = target.closest('[data-dismiss]');
        if (dismiss) { dismiss.closest('[data-dismissible]').remove(); return; }

        var step = target.closest('[data-step]');
        if (step) { stepDrawer(parseInt(step.dataset.step, 10)); return; }

        if (target.closest('[data-copy-entry]')) { copy(entryAsText(), t('entry_copied')); return; }

        if (target.closest('[data-hide-like]')) { hideLike(); return; }

        var part = target.closest('[data-copy-part]');
        if (part) { copy($('[data-field="' + part.dataset.copyPart + '"]', drawer).textContent, t('copied')); return; }

        if (target.closest('[data-copy-link]')) { copy(window.location.href, t('link_copied')); return; }

        var confirmBtn = target.closest('[data-confirm]');
        if (confirmBtn) {
            var dialog = document.getElementById(confirmBtn.dataset.confirm);
            if (dialog) {
                event.preventDefault();
                var menu = confirmBtn.closest('details[data-menu]');
                if (menu) menu.open = false;
                dialog.returnValue = '';
                dialog.showModal();
            }
            return;
        }

        if (target.closest('[data-live]')) { setLive(!liveOn); return; }

        if (target.closest('[data-live-show]')) { showPending(); return; }
    });

    // Confirm dialogs submit their form when the red button is pressed.
    $all('dialog[data-form]').forEach(function (dialog) {
        dialog.addEventListener('close', function () {
            if (dialog.returnValue === 'confirm') {
                var form = document.getElementById(dialog.dataset.form);
                if (form) {
                    startLoading();
                    form.submit();
                }
            }
        });
    });

    // ---------- Live ----------

    var liveBtn = $('[data-live]');
    var livePill = $('[data-live-pill]');
    var liveOn = false;
    var liveTimer = null;
    var liveSize = Number(config.size || 0);
    var pendingHtml = '';
    var pendingCount = 0;
    var polling = false; // one check at a time, so a slow answer never adds the same entries twice
    var pollFails = 0;
    var needsReload = null; // the message to show when only a reload can bring the list up to date

    function tailUrl() {
        var params = new URLSearchParams(config.filters || {});
        params.set('file', config.file);
        params.set('after', String(liveSize));
        return config.tailUrl + '?' + params.toString();
    }

    function updatePill() {
        if (!livePill) return;
        var text = $('[data-live-text]', livePill);
        if (needsReload) {
            text.textContent = t(needsReload);
        } else {
            text.textContent = t(pendingCount === 1 ? 'new_one' : 'new_many', { n: pendingCount });
        }
        livePill.hidden = !needsReload && pendingCount === 0;
    }

    function showPending() {
        var list = document.getElementById('ll-entries');
        if (needsReload || !list || list.tagName !== 'OL' || !list.classList.contains('ll-entries')) {
            window.location.reload();
            return;
        }
        var holder = document.createElement('ol');
        holder.innerHTML = pendingHtml;
        var rows = Array.prototype.slice.call(holder.children);
        rows.forEach(function (row) { row.classList.add('is-new'); });
        for (var i = rows.length - 1; i >= 0; i--) list.insertBefore(rows[i], list.firstChild);
        toast(t(pendingCount === 1 ? 'added_one' : 'added_many', { n: pendingCount }));
        pendingHtml = '';
        pendingCount = 0;
        updatePill();
        if (drawer && drawer.open) updateStepButtons();
    }

    function poll() {
        if (document.hidden || needsReload || polling) return;
        polling = true;
        fetch(tailUrl(), { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
            .then(function (response) {
                if (!response.ok) throw new Error('HTTP ' + response.status);
                return response.json();
            })
            .then(function (data) {
                pollFails = 0;
                if (data.reset || data.skipped) {
                    needsReload = data.reset ? 'file_changed' : 'live_skipped';
                    updatePill();
                    return;
                }
                liveSize = data.size;
                if (data.count > 0) {
                    pendingHtml = data.html + pendingHtml;
                    pendingCount += data.count;
                    var nearTop = window.scrollY < 300 && !(drawer && drawer.open && !isDocked());
                    if (nearTop) {
                        showPending();
                    } else {
                        updatePill();
                    }
                }
            })
            .catch(function () {
                // One miss can be a short hiccup. Several in a row: signed out, or the site is down.
                pollFails++;
                if (pollFails >= 3) {
                    needsReload = 'live_lost';
                    updatePill();
                }
            })
            .finally(function () { polling = false; });
    }

    function setLive(on) {
        if (!liveBtn) return;
        liveOn = on;
        liveBtn.setAttribute('aria-pressed', on ? 'true' : 'false');
        try { localStorage.setItem('loglens-live', on ? '1' : '0'); } catch (e) {}
        clearInterval(liveTimer);
        if (on) {
            poll();
            liveTimer = setInterval(poll, Math.max(1, Number(config.liveInterval || 5)) * 1000);
        }
        toast(t(on ? 'live_on' : 'live_off'));
    }

    if (liveBtn) {
        var saved = null;
        try { saved = localStorage.getItem('loglens-live'); } catch (e) {}
        if (saved === '1') {
            liveOn = true;
            liveBtn.setAttribute('aria-pressed', 'true');
            liveTimer = setInterval(poll, Math.max(1, Number(config.liveInterval || 5)) * 1000);
        }
        document.addEventListener('visibilitychange', function () {
            if (!document.hidden && liveOn) poll();
        });
    }

    // ---------- Compact / full rows ----------

    function setRows(mode) {
        document.documentElement.setAttribute('data-rows', mode);
        try { localStorage.setItem('loglens-rows', mode); } catch (e) {}
        $all('[data-rows-set]').forEach(function (btn) {
            btn.setAttribute('aria-pressed', btn.dataset.rowsSet === mode ? 'true' : 'false');
        });
    }

    function toggleRows() {
        setRows(document.documentElement.getAttribute('data-rows') === 'full' ? 'compact' : 'full');
    }

    document.addEventListener('click', function (event) {
        var btn = event.target.closest('[data-rows-set]');
        if (btn) setRows(btn.dataset.rowsSet);
    });
    setRows(document.documentElement.getAttribute('data-rows') === 'full' ? 'full' : 'compact');

    if (drawer) {
        // Moving across the wide-screen size while the panel is open: reopen it the other way.
        // The close event comes a moment later, so the reopening happens there.
        var reopenOffset = null;
        wide.addEventListener('change', function () {
            if (!drawer.open || currentOffset === null) return;
            reopenOffset = currentOffset;
            drawer.close();
        });

        drawer.addEventListener('close', function () {
            document.documentElement.classList.remove('ll-docked');
            if (reopenOffset !== null) {
                currentOffset = reopenOffset;
                reopenOffset = null;
                showDrawer();
                markCurrent(currentOffset);
                updateStepButtons();
                return;
            }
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
            showDrawer();
            markCurrent(currentOffset);
            updateStepButtons();
            if (lastTrigger) lastTrigger.scrollIntoView({ block: 'center' });
        }
    }

    // ---------- Loading ----------
    // Every filter, tab and page change reads the log file again on the server, which can take a few
    // seconds for a big file. Show that something is happening while the next page loads.

    var loading = $('[data-loading]');
    var loadingTimers = [];

    function startLoading(name) {
        if (!loading || document.documentElement.classList.contains('ll-is-loading')) return;
        document.documentElement.classList.add('ll-is-loading');
        $('[data-loading-text]', loading).textContent = t('loading', { name: name || config.file || '' });
        var hint = $('[data-loading-hint]', loading);
        hint.hidden = true;
        // Fast pages only get the thin bar at the top; slow ones also get a message.
        loadingTimers.push(setTimeout(function () { loading.hidden = false; }, 400));
        loadingTimers.push(setTimeout(function () { hint.hidden = false; }, 3000));
    }

    function stopLoading() {
        loadingTimers.forEach(clearTimeout);
        loadingTimers = [];
        document.documentElement.classList.remove('ll-is-loading');
        if (loading) loading.hidden = true;
    }

    // Coming back with the browser's back button shows the old page from memory: no loader there.
    window.addEventListener('pageshow', stopLoading);

    function fileLabel(id) {
        return String(id || '').split(/[\/:]/).pop();
    }

    // Leave empty fields out of the address so links stay short.
    var filters = document.getElementById('ll-filters');
    function submitFilters() {
        // form.elements also has fields placed elsewhere with form="ll-filters" (Per page).
        Array.prototype.slice.call(filters.elements).forEach(function (field) {
            if (field.name && !field.disabled && field.value === '') {
                field.disabled = true;
                field.dataset.llSkipped = '1';
            }
        });
        var fileSelect = document.getElementById('ll-file');
        var chosen = fileSelect && fileSelect.selectedOptions[0];
        startLoading(chosen ? chosen.textContent.replace(/\s+/g, ' ').trim() : null);
        filters.submit();
    }
    if (filters) {
        filters.addEventListener('submit', function (event) {
            event.preventDefault();
            submitFilters();
        });
        // Turn skipped fields back on when the page comes back from the back/forward cache.
        window.addEventListener('pageshow', function () {
            Array.prototype.slice.call(filters.elements).filter(function (field) { return field.dataset.llSkipped; }).forEach(function (field) {
                field.disabled = false;
                delete field.dataset.llSkipped;
            });
        });
    }

    // ---------- From / To calendar ----------

    // Days are kept as "2026-12-31" and counted in UTC, so the visitor's own time zone never shifts them.
    var cal = document.getElementById('ll-calendar');
    var calBtn = null;   // the button that opened it
    var calInput = null; // the field it fills in
    var calPicked = '';
    var calFocus = '';   // the day the arrow keys are on, also decides the month shown

    function dayDate(day) { return new Date(day + 'T00:00:00Z'); }
    function dayKey(date) { return date.toISOString().slice(0, 10); }
    function dayText(date, options) {
        options.timeZone = 'UTC';
        try { return new Intl.DateTimeFormat(document.documentElement.lang || undefined, options).format(date); }
        catch (e) { return new Intl.DateTimeFormat(undefined, options).format(date); }
    }
    function addDays(day, n) {
        var date = dayDate(day);
        date.setUTCDate(date.getUTCDate() + n);
        return dayKey(date);
    }
    // 31 January plus one month is the last day of February.
    function addMonths(day, n) {
        var date = dayDate(day);
        var last = new Date(Date.UTC(date.getUTCFullYear(), date.getUTCMonth() + n + 1, 0));
        return dayKey(new Date(Date.UTC(last.getUTCFullYear(), last.getUTCMonth(), Math.min(date.getUTCDate(), last.getUTCDate()))));
    }

    // 0 is Sunday. Follows the visitor's country where the browser knows it.
    var weekStart = (function () {
        try {
            var locale = new Intl.Locale(navigator.language);
            var info = locale.getWeekInfo ? locale.getWeekInfo() : locale.weekInfo;
            if (info) return info.firstDay % 7;
        } catch (e) {}
        return 1;
    })();

    function calOther() { return document.getElementById(calInput.id === 'll-from' ? 'll-to' : 'll-from'); }

    function drawCalendar(moveKeyboard) {
        var first = dayDate(calFocus.slice(0, 8) + '01');
        var day = addDays(dayKey(first), -((first.getUTCDay() - weekStart + 7) % 7));
        var other = calOther().value.slice(0, 10);
        var from = calInput.id === 'll-from' ? calPicked : other;
        var to = calInput.id === 'll-from' ? other : calPicked;

        $('[data-cal-name]', cal).textContent = dayText(first, { month: 'long', year: 'numeric' });
        $('[data-cal-done]', cal).disabled = calPicked === '';

        var week = $('[data-cal-week]', cal);
        var body = $('[data-cal-days]', cal);
        week.textContent = '';
        body.textContent = '';
        for (var i = 0; i < 42; i++) {
            var date = dayDate(day);
            if (i < 7) {
                var name = document.createElement('th');
                name.scope = 'col';
                name.textContent = dayText(date, { weekday: 'short' });
                week.appendChild(name);
            }
            if (i % 7 === 0) body.appendChild(document.createElement('tr'));

            var button = document.createElement('button');
            button.type = 'button';
            button.dataset.day = day;
            button.textContent = date.getUTCDate();
            button.tabIndex = day === calFocus ? 0 : -1;
            button.setAttribute('aria-label', dayText(date, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }));
            button.setAttribute('aria-pressed', day === calPicked ? 'true' : 'false');
            if (day === cal.dataset.today) button.setAttribute('aria-current', 'date');
            if (date.getUTCMonth() !== first.getUTCMonth()) button.classList.add('is-outside');
            if (day === other) button.classList.add('is-other');

            var cell = document.createElement('td');
            if (from && to && day > from && day < to) cell.className = 'is-between';
            cell.appendChild(button);
            body.lastChild.appendChild(cell);
            day = addDays(day, 1);
        }
        if (moveKeyboard) $('[data-day="' + calFocus + '"]', cal).focus();
    }

    // Under the button, or above it when there is no room. Small screens get it in the middle.
    function placeCalendar() {
        if (!cal.open) return;
        var small = window.innerWidth <= 520;
        cal.style.margin = small ? '' : '0';
        if (small) { cal.style.left = cal.style.top = ''; return; }
        var at = calBtn.getBoundingClientRect();
        var top = at.bottom + 6;
        if (top + cal.offsetHeight > window.innerHeight - 8 && at.top - cal.offsetHeight - 6 >= 8) top = at.top - cal.offsetHeight - 6;
        cal.style.top = Math.max(8, Math.min(top, window.innerHeight - cal.offsetHeight - 8)) + 'px';
        cal.style.left = Math.max(12, Math.min(at.left, document.documentElement.clientWidth - cal.offsetWidth - 12)) + 'px';
    }

    function openCalendar(button) {
        calBtn = button;
        calInput = document.getElementById(button.dataset.openCalendar);
        calPicked = calInput.value.slice(0, 10);
        calFocus = calPicked || calOther().value.slice(0, 10) || cal.dataset.today;
        var time = calInput.value.slice(11, 16) || (calInput.id === 'll-from' ? '00:00' : '23:59');
        $('[data-cal-title]', cal).textContent = document.getElementById(calInput.id + '-label').textContent;
        $('[data-cal-hour]', cal).value = time.slice(0, 2);
        $('[data-cal-minute]', cal).value = time.slice(3, 5);
        $('[data-cal-clear]', cal).hidden = calPicked === '';
        cal.returnValue = '';
        cal.showModal();
        drawCalendar(true);
        placeCalendar();
    }

    // "7" becomes "07", and "99" the highest hour or minute there is.
    function tidyTime(input, by) {
        var max = input.hasAttribute('data-cal-hour') ? 23 : 59;
        var n = parseInt(input.value.replace(/\D/g, ''), 10) || 0;
        n = by ? (Math.min(n, max) + by + max + 1) % (max + 1) : Math.min(n, max);
        input.value = (n < 10 ? '0' : '') + n;
        return input.value;
    }

    function setTime(value) {
        calInput.value = value;
        // A range that ends before it starts finds nothing, so the other end goes back to any time.
        var from = document.getElementById('ll-from');
        var to = document.getElementById('ll-to');
        if (from.value && to.value && from.value > to.value) calOther().value = '';
        submitFilters();
    }

    if (cal && filters) {
        cal.addEventListener('click', function (event) {
            var day = event.target.closest('[data-day]');
            var month = event.target.closest('[data-cal-month]');
            if (day) {
                calPicked = calFocus = day.dataset.day;
                drawCalendar(true);
            } else if (month) {
                calFocus = addMonths(calFocus, parseInt(month.dataset.calMonth, 10));
                drawCalendar(false);
            } else if (event.target.closest('[data-cal-clear]')) {
                cal.close();
                setTime('');
            } else if (event.target === cal || event.target.closest('[data-cal-cancel]')) {
                cal.close();
            }
        });
        cal.addEventListener('keydown', function (event) {
            if (event.target.matches('[data-cal-hour], [data-cal-minute]')) {
                if (event.key === 'ArrowUp' || event.key === 'ArrowDown') {
                    event.preventDefault();
                    tidyTime(event.target, event.key === 'ArrowUp' ? 1 : -1);
                }
                return;
            }
            if (!event.target.dataset.day) return;
            var move = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -7, ArrowDown: 7 }[event.key];
            if (move) calFocus = addDays(calFocus, move);
            else if (event.key === 'PageUp') calFocus = addMonths(calFocus, -1);
            else if (event.key === 'PageDown') calFocus = addMonths(calFocus, 1);
            // Enter picks a day; Enter on the picked day is the same as Done.
            else if (event.key === 'Enter' && event.target.dataset.day === calPicked) { event.preventDefault(); cal.close('set'); return; }
            else return;
            event.preventDefault();
            drawCalendar(true);
        });
        $all('.ll-cal-time input', cal).forEach(function (input) {
            input.addEventListener('focus', function () { input.select(); });
            input.addEventListener('blur', function () { tidyTime(input); });
        });
        cal.addEventListener('close', function () {
            calBtn.focus();
            if (cal.returnValue !== 'set' || calPicked === '') return;
            setTime(calPicked + 'T' + tidyTime($('[data-cal-hour]', cal)) + ':' + tidyTime($('[data-cal-minute]', cal)));
        });
        window.addEventListener('resize', placeCalendar);
        window.addEventListener('scroll', placeCalendar, { passive: true });
        // The label points at the hidden field; send it to the button people can see.
        $all('[data-open-calendar]').forEach(function (button) {
            document.getElementById(button.dataset.openCalendar + '-label').htmlFor = button.id;
        });
    }

    // ---------- How to search ----------

    var ask = document.getElementById('ll-search-help');
    var askMode = 'words';

    function askField(name) { return $('[data-ask="' + name + '"]', ask); }

    // The same pieces the server sees: -word, "two words" and -"two words".
    function searchPieces(text) {
        return (text.match(/-?"[^"]+"|\S+/g) || []);
    }

    // What the boxes come to, written the way the search box takes it.
    function askedSearch() {
        if (askMode === 'pattern') return askField('pattern').value.trim();
        var exact = askField('exact').value.replace(/"/g, '').trim();
        var without = searchPieces(askField('without').value)
            .filter(function (piece) { return piece.replace(/[-"]/g, '') !== ''; })
            .map(function (piece) { return piece.charAt(0) === '-' ? piece : '-' + piece; });
        return [askField('all').value.trim(), exact ? '"' + exact + '"' : ''].concat(without)
            .filter(function (piece) { return piece !== ''; }).join(' ');
    }

    function setAskMode(mode) {
        askMode = mode;
        $all('[data-ask-mode]', ask).forEach(function (btn) {
            btn.setAttribute('aria-pressed', btn.dataset.askMode === mode ? 'true' : 'false');
        });
        $all('[data-ask-panel]', ask).forEach(function (panel) { panel.hidden = panel.dataset.askPanel !== mode; });
        showAsked();
    }

    function showAsked() {
        var text = askedSearch();
        $('[data-ask-result]', ask).hidden = text === '' || askMode === 'pattern';
        $('[data-ask-text]', ask).textContent = text;
    }

    function openSearchHelp() {
        var text = document.getElementById('ll-search').value.trim();
        var byPattern = $('[data-search-pattern]').value === '1';
        var all = [], exact = '', without = [];
        if (!byPattern) {
            searchPieces(text).forEach(function (piece) {
                if (piece.length > 1 && piece.charAt(0) === '-') without.push(piece.slice(1));
                else if (!exact && /^".+"$/.test(piece)) exact = piece.slice(1, -1);
                else all.push(piece);
            });
        }
        askField('all').value = all.join(' ');
        askField('exact').value = exact;
        askField('without').value = without.join(' ');
        askField('pattern').value = byPattern ? text : '';
        setAskMode(byPattern ? 'pattern' : 'words');
        ask.returnValue = '';
        ask.showModal();
        askField(byPattern ? 'pattern' : 'all').focus();
    }

    if (ask && filters) {
        ask.addEventListener('input', showAsked);
        ask.addEventListener('click', function (event) {
            var mode = event.target.closest('[data-ask-mode]');
            if (mode) setAskMode(mode.dataset.askMode);
            // A click outside the box lands on the dialog itself.
            if (event.target === ask || event.target.closest('[data-ask-cancel]')) ask.close();
        });
        ask.addEventListener('close', function () {
            if (ask.returnValue !== 'search') return;
            document.getElementById('ll-search').value = askedSearch();
            $('[data-search-pattern]').value = askMode === 'pattern' && askedSearch() !== '' ? '1' : '';
            submitFilters();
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

        var docked = isDocked();
        var drawerOpen = drawer && drawer.open;
        // Another dialog (help, confirm) on top: leave the keys to it.
        if ($all('dialog[open]').some(function (d) { return d !== drawer; })) return;
        // A panel beside the list doesn't block the page, so only the modal panel turns keys off.
        var blocked = drawerOpen && !docked;

        switch (event.key) {
            case '/':
                if (blocked) return;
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
                if (blocked) return;
                var pageLink = $('.ll-pagination a[rel="' + (event.key === '[' ? 'prev' : 'next') + '"]');
                if (pageLink) window.location.href = pageLink.href;
                break;
            case 't':
                toggleTheme();
                break;
            case 'g':
                if (blocked) return;
                var otherTab = $('.ll-tab:not([aria-current])');
                if (otherTab) window.location.href = otherTab.href;
                break;
            case 'l':
                if (blocked || !liveBtn) return;
                setLive(!liveOn);
                break;
            case 'v':
                if (blocked) return;
                toggleRows();
                break;
            case 'Escape':
                if (docked) { drawer.close(); break; }
                $all('details[data-menu][open]').forEach(function (menu) {
                    menu.open = false;
                    $('summary', menu).focus();
                });
                break;
            case '?':
                if (blocked) return;
                event.preventDefault();
                $('#ll-help').showModal();
                break;
        }
    });

    // Links to another page of the viewer (tabs, levels, pages, timeline bars, files).
    // Added last, so clicks that open an entry in the panel have already been handled.
    var indexPath = config.indexUrl ? new URL(config.indexUrl, window.location.href).pathname : null;
    document.addEventListener('click', function (event) {
        if (event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        var link = event.target.closest('a[href]');
        if (!link || link.target || link.hasAttribute('download') || link.hasAttribute('data-no-loader')) return;
        var url = new URL(link.href, window.location.href);
        if (!indexPath || url.origin !== window.location.origin || url.pathname !== indexPath) return;
        if (url.href.split('#')[0] === window.location.href.split('#')[0]) return;
        startLoading(fileLabel(url.searchParams.get('file') || config.file));
    });

    // ---------- Big files ----------

    // A big file shows its newest entries first. Ask again for the counts, page numbers and timeline,
    // then put them in place. The list stays as it is when it already holds the right entries.
    function fillCounts() {
        if (document.body.getAttribute('data-ready') !== '0') return;
        fetch(window.location.href, { headers: { 'X-LogLens-Fill': '1', 'Accept': 'text/html' }, credentials: 'same-origin' })
            .then(function (response) {
                if (!response.ok) throw new Error('HTTP ' + response.status);
                return response.text();
            })
            .then(function (html) {
                var next = new DOMParser().parseFromString(html, 'text/html');
                if (!$('[data-fill]', next)) throw new Error('Not the log page'); // signed out, for example
                $all('[data-fill]', next).forEach(function (fresh) {
                    var name = fresh.getAttribute('data-fill');
                    var old = $('[data-fill="' + name + '"]');
                    if (!old) return;
                    if (name === 'list' && old.getAttribute('data-fill-key') === fresh.getAttribute('data-fill-key')) return;
                    old.replaceWith(document.importNode(fresh, true));
                });
                document.body.setAttribute('data-ready', '1');
                if (currentOffset !== null) markCurrent(currentOffset);
            })
            .catch(function () {
                // Without this the page would say "Counting" forever.
                $all('.ll-counting, .ll-empty .ll-spinner ~ p').forEach(function (el) { el.textContent = t('count_failed'); });
                $all('.ll-empty .ll-spinner, .ll-empty .ll-spinner ~ h2').forEach(function (el) { el.hidden = true; });
            });
    }

    fillCounts();
    labelThemeButton(document.documentElement.getAttribute('data-theme') || 'dark');
})();
