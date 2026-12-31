/* Log Lens site: theme, copy buttons, and the small in-browser copy of the viewer. No dependencies. */
(function () {
    'use strict';

    // ---------- Helpers ----------

    function $(selector, root) { return (root || document).querySelector(selector); }
    function $all(selector, root) { return Array.prototype.slice.call((root || document).querySelectorAll(selector)); }

    // el('div', { class: 'x', onclick: fn }, 'text', node, ...)
    function el(tag, attrs) {
        var node = document.createElement(tag);
        Object.keys(attrs || {}).forEach(function (name) {
            var value = attrs[name];
            if (value === null || value === undefined || value === false) return;
            if (name.slice(0, 2) === 'on') node.addEventListener(name.slice(2), value);
            else node.setAttribute(name, value === true ? '' : value);
        });
        Array.prototype.slice.call(arguments, 2).forEach(function (child) {
            if (child === null || child === undefined) return;
            node.append(child);
        });
        return node;
    }

    var toastTimer = null;
    function toast(text) {
        var box = $('[data-toast]');
        box.textContent = text;
        box.classList.add('is-on');
        clearTimeout(toastTimer);
        toastTimer = setTimeout(function () { box.classList.remove('is-on'); }, 2200);
    }

    function copy(text) {
        var failed = function () { toast('Copy did not work in this browser'); };
        if (!navigator.clipboard) { failed(); return; }
        navigator.clipboard.writeText(text).then(function () { toast('Copied'); }, failed);
    }

    $all('[data-copy]').forEach(function (button) {
        button.addEventListener('click', function () { copy(document.getElementById(button.dataset.copy).textContent); });
    });

    // ---------- Theme ----------

    var themeButton = $('[data-theme-toggle]');
    function labelTheme() {
        var dark = document.documentElement.getAttribute('data-theme') === 'dark';
        themeButton.setAttribute('aria-label', dark ? 'Switch to light theme' : 'Switch to dark theme');
    }
    themeButton.addEventListener('click', function () {
        var next = document.documentElement.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
        document.documentElement.setAttribute('data-theme', next);
        try { localStorage.setItem('loglens-site-theme', next); } catch (e) {}
        labelTheme();
    });
    labelTheme();

    // ---------- Demo data ----------

    var demo = document.getElementById('demo');
    var LEVELS = ['critical', 'error', 'warning', 'notice', 'info', 'debug'];
    var BUCKET = 6 * 3600 * 1000;

    function capital(word) { return word.charAt(0).toUpperCase() + word.slice(1); }
    function plural(n, one, many) { return n + ' ' + (n === 1 ? one : many); }
    function shortPath(path) { return path.replace('/var/www/', ''); }
    function isVendor(path) { return path.indexOf('/vendor/') !== -1; }

    function traceText(entry) {
        if (!entry.exception) return '';
        var steps = entry.exception.steps;
        return steps.map(function (step, i) { return '#' + i + ' ' + step[0] + '(' + step[1] + '): ' + step[2]; })
            .concat('#' + steps.length + ' {main}').join('\n');
    }

    // The entry as Laravel writes it to the file.
    function rawText(entry) {
        var head = '[' + entry.time + '] production.' + entry.level.toUpperCase() + ': ' + entry.message;
        if (!entry.exception) return head + (entry.details ? ' ' + JSON.stringify(entry.details) : '');
        var details = JSON.stringify(entry.details || {}).slice(1, -1);
        return head + ' {' + (details ? details + ',' : '') + '"exception":"[object] (' + entry.exception.type.replace(/\\/g, '\\\\')
            + '(code: 0): ' + entry.message + ' at ' + entry.exception.file + ':' + entry.exception.line + ')\n[stacktrace]\n'
            + traceText(entry) + '\n"} ';
    }

    // Same idea as the package: numbers and quoted values don't make a message different.
    function groupKey(entry) {
        return entry.level + '|' + entry.message.replace(/'[^']*'/g, "'*'").replace(/"[^"]*"/g, '"*"').replace(/\d+(\.\d+)?/g, '#');
    }

    var entries = window.LOG_LENS_DEMO.map(function (entry, i) {
        var at = Date.parse(entry.time.replace(' ', 'T') + 'Z');
        return Object.assign({ id: i, at: at, raw: rawText(entry), key: groupKey(entry), bucket: Math.floor(at / BUCKET) * BUCKET }, entry);
    });
    var newestFirst = entries.slice().reverse();

    // The made-up log stops here, so "Last hour" and "Today" count back from this moment.
    var NOW = Date.parse('2026-12-16T17:00:00Z');
    var RANGES = { hour: NOW - 3600 * 1000, today: Date.parse('2026-12-16T00:00:00Z') };

    // ---------- Demo state ----------

    var state = { search: '', levels: [], view: 'entries', bucket: null, range: null, key: null, hidden: [], open: null };

    function levelIsOn(level) { return level === 'all' ? !state.levels.length : state.levels.indexOf(level) !== -1; }

    // Words must all match, -word leaves out, "two words" matches exactly.
    function terms(search) {
        var out = { include: [], exclude: [] };
        var pattern = /(-?)"([^"]+)"|(-?)(\S+)/g;
        var m;
        while ((m = pattern.exec(search)) !== null) {
            var word = (m[2] || m[4] || '').toLowerCase();
            if (!word || word === '-') continue;
            (m[1] === '-' || m[3] === '-' ? out.exclude : out.include).push(word);
        }
        return out;
    }

    function matchesSearch(entry, words) {
        var text = entry.raw.toLowerCase();
        return words.include.every(function (w) { return text.indexOf(w) !== -1; })
            && !words.exclude.some(function (w) { return text.indexOf(w) !== -1; });
    }

    function highlighted(text, words) {
        var out = document.createDocumentFragment();
        if (!words.include.length) { out.append(text); return out; }
        var escaped = words.include.slice().sort(function (a, b) { return b.length - a.length; })
            .map(function (w) { return w.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'); });
        text.split(new RegExp('(' + escaped.join('|') + ')', 'ig')).forEach(function (part, i) {
            if (part) out.append(i % 2 ? el('mark', null, part) : part);
        });
        return out;
    }

    // ---------- Drawing ----------

    var list = $('[data-list]', demo);
    var panel = $('[data-panel]', demo);
    var search = document.getElementById('demo-search');

    function drawChips() {
        var counts = {};
        entries.forEach(function (e) { counts[e.level] = (counts[e.level] || 0) + 1; });
        var chip = function (level, label, count) {
            return el('button', {
                type: 'button', class: 'chip lv-' + level, 'data-level': level, 'aria-pressed': String(levelIsOn(level)),
            }, level === 'all' ? null : el('i'), label, el('span', null, String(count)));
        };
        $('[data-chips]', demo).replaceChildren.apply($('[data-chips]', demo), [chip('all', 'All', entries.length)]
            .concat(LEVELS.map(function (level) { return chip(level, capital(level), counts[level] || 0); })));
    }

    function dayLabel(ms) {
        var d = new Date(ms);
        return 'Dec ' + d.getUTCDate() + ', ' + String(d.getUTCHours()).padStart(2, '0') + ':00';
    }

    function drawTimeline(found) {
        var first = entries[0].bucket;
        var last = entries[entries.length - 1].bucket;
        var bars = [];
        for (var t = first; t <= last; t += BUCKET) bars.push({ at: t, total: 0, error: 0, warning: 0 });
        found.forEach(function (e) {
            var bar = bars[(e.bucket - first) / BUCKET];
            bar.total++;
            if (e.level === 'error' || e.level === 'critical') bar.error++;
            if (e.level === 'warning') bar.warning++;
        });
        var max = Math.max.apply(null, bars.map(function (b) { return b.total; }).concat(1));

        var picked = state.bucket !== null || state.range !== null;
        var row = el('div', { class: 'bars' + (picked ? ' has-pick' : ''), role: 'group', 'aria-label': 'Entries per 6 hours' });
        bars.forEach(function (bar) {
            var stack = el('span', { class: 'stack' });
            stack.style.height = (bar.total / max * 100) + '%';
            [['other', bar.total - bar.error - bar.warning], ['warning', bar.warning], ['error', bar.error]].forEach(function (part) {
                if (!part[1]) return;
                var seg = el('i', { class: 's-' + part[0] });
                seg.style.flexGrow = part[1];
                stack.append(seg);
            });
            var label = dayLabel(bar.at) + ': ' + plural(bar.total, 'entry', 'entries') + (bar.error ? ', ' + plural(bar.error, 'error', 'errors') : '');
            var inside = state.bucket === bar.at || (state.range !== null && bar.at + BUCKET > RANGES[state.range]);
            row.append(el('button', {
                type: 'button', class: 'bar' + (inside ? ' is-in' : ''), title: label, 'aria-label': label,
                'data-bucket': bar.at, 'aria-pressed': String(state.bucket === bar.at),
            }, stack));
        });

        $('[data-timeline]', demo).replaceChildren(row, el('div', { class: 'axis' },
            el('span', null, dayLabel(first)),
            !picked
                ? el('span', { class: 'tip' }, 'Click a bar to see only that time')
                : el('button', { type: 'button', class: 'linkish', 'data-all-times': true }, 'Show all times'),
            el('span', null, dayLabel(last))));
    }

    function entryRow(entry, words) {
        var exc = entry.exception;
        var body = el('span', { class: 'msg' }, highlighted(entry.message, words));
        if (exc) {
            body.append(el('span', { class: 'sub' }, exc.type.split('\\').pop() + ' · ' + exc.file.split('/').pop() + ':' + exc.line));
        }
        return el('button', { type: 'button', class: 'row lv-' + entry.level + (state.open === entry.id ? ' is-open' : ''), 'data-entry': entry.id },
            el('span', { class: 'badge lv-' + entry.level }, entry.level.toUpperCase()), el('time', null, entry.time), body);
    }

    function groupRow(group, words) {
        var entry = group.newest;
        return el('button', { type: 'button', class: 'row is-group lv-' + entry.level, 'data-key': entry.key },
            el('span', { class: 'n' }, String(group.count)),
            el('span', { class: 'badge lv-' + entry.level }, entry.level.toUpperCase()),
            el('span', { class: 'msg' }, highlighted(entry.message, words),
                el('span', { class: 'sub' }, 'Last seen ' + entry.time.slice(5, 16) + ' · first seen ' + group.oldest.time.slice(5, 16))));
    }

    function draw() {
        var words = terms(state.search);
        // The timeline ignores the picked time, so another bar can be clicked.
        var base = newestFirst.filter(function (e) {
            return (!state.levels.length || levelIsOn(e.level)) && state.hidden.indexOf(e.key) === -1 && matchesSearch(e, words);
        });
        var found = base.filter(function (e) {
            return (state.bucket === null || e.bucket === state.bucket) && (state.range === null || e.at >= RANGES[state.range]) && (state.key === null || e.key === state.key);
        });

        $all('[data-level]', demo).forEach(function (b) { b.setAttribute('aria-pressed', String(levelIsOn(b.dataset.level))); });
        $all('[data-range]', demo).forEach(function (b) { b.setAttribute('aria-pressed', String(b.dataset.range === state.range)); });
        $all('[data-view-set]', demo).forEach(function (b) { b.setAttribute('aria-pressed', String(b.dataset.viewSet === state.view)); });
        drawTimeline(base);

        var count = $('[data-count]', demo);
        var rows;
        if (state.view === 'groups') {
            var groups = {};
            found.forEach(function (e) {
                var g = groups[e.key] || (groups[e.key] = { count: 0, newest: e });
                g.count++;
                g.oldest = e;
            });
            var sorted = Object.keys(groups).map(function (k) { return groups[k]; }).sort(function (a, b) { return b.count - a.count; });
            rows = sorted.map(function (g) { return groupRow(g, words); });
            count.textContent = plural(sorted.length, 'message', 'different messages') + ' in ' + plural(found.length, 'entry', 'entries');
        } else {
            rows = found.map(function (e) { return entryRow(e, words); });
            if (state.key !== null) {
                count.replaceChildren(found.length + ' like this · ', el('button', { type: 'button', class: 'linkish', 'data-back': true }, 'Back to groups'));
            } else {
                count.textContent = plural(found.length, 'entry', 'entries');
            }
        }

        if (state.hidden.length) {
            count.append(' · ' + plural(state.hidden.length, 'message', 'messages') + ' hidden ',
                el('button', { type: 'button', class: 'linkish', 'data-show-hidden': true }, 'Show again'));
        }

        if (!rows.length) {
            rows = [el('div', { class: 'nothing' }, el('strong', null, 'Nothing matches these filters'),
                'Try a different word, level or time.', el('button', { type: 'button', class: 'linkish', 'data-clear': true }, 'Clear filters'))];
        }
        list.replaceChildren.apply(list, rows);
        list.scrollTop = 0;
    }

    // ---------- Entry panel ----------

    function stepNode(step) {
        var vendor = isVendor(step[0]);
        return el('li', { class: vendor ? 'vendor' : 'mine' }, el('b', null, step[2]), el('span', null, shortPath(step[0]) + ':' + step[1]));
    }

    // Vendor steps in a row are folded into one line.
    function traceNode(steps) {
        var box = el('ol', { class: 'frames' });
        for (var i = 0; i < steps.length;) {
            var run = [];
            while (i < steps.length && isVendor(steps[i][0])) run.push(steps[i++]);
            if (run.length > 1) {
                box.append(el('li', { class: 'fold has-steps' }, el('details', null,
                    el('summary', null, run.length + ' steps in vendor packages'),
                    el.apply(null, ['ol', null].concat(run.map(stepNode))))));
            } else if (run.length) {
                box.append(stepNode(run[0]));
            }
            if (i < steps.length) box.append(stepNode(steps[i++]));
        }
        return box;
    }

    function part(title, name, content) {
        return el('section', null, el('div', { class: 'part-head' }, el('h4', null, title),
            el('button', { type: 'button', 'data-copy-part': name, 'aria-label': 'Copy ' + title.toLowerCase() }, 'Copy')), content);
    }

    function partText(entry, name) {
        if (name === 'trace') return traceText(entry);
        return name === 'details' ? JSON.stringify(entry.details, null, 4) : entry.message;
    }

    function openEntry(id) {
        var entry = entries[id];
        state.open = id;
        $all('.row', list).forEach(function (row) { row.classList.toggle('is-open', row.dataset.entry === String(id)); });

        var body = el('div', { class: 'panel-body' });
        if (entry.exception) {
            body.append(el('div', { class: 'exc' }, el('b', null, entry.exception.type), shortPath(entry.exception.file) + ':' + entry.exception.line));
        }
        body.append(part('Message', 'message', el('pre', null, entry.message)));
        if (entry.details) {
            body.append(part('Details', 'details', el('pre', null, partText(entry, 'details'))));
        }
        if (entry.exception) {
            body.append(part('Stack trace', 'trace', traceNode(entry.exception.steps)));
        }

        panel.replaceChildren(el('div', { class: 'panel-head' },
            el('span', { class: 'badge lv-' + entry.level }, entry.level.toUpperCase()), el('time', null, entry.time.slice(5)),
            el('button', { type: 'button', 'data-close': true }, 'Close')), body, el('div', { class: 'panel-foot' },
            el('button', { type: 'button', class: 'quiet', 'data-hide-like': true }, 'Hide entries like this'),
            el('button', { type: 'button', 'data-copy-entry': true }, 'Copy entry')));
        panel.hidden = false;
        panel.scrollTop = 0;
        panel.parentNode.classList.add('has-panel');

        // On small screens the panel covers the list, so the keyboard has to move with it.
        var row = $('[data-entry="' + id + '"]', list);
        if (getComputedStyle(panel).position === 'absolute') panel.focus({ preventScroll: true });
        else if (row) { row.focus({ preventScroll: true }); keepInView(row); }
    }

    function closeEntry(moveFocus) {
        if (state.open === null) return;
        var row = $('[data-entry="' + state.open + '"]', list);
        state.open = null;
        panel.hidden = true;
        panel.parentNode.classList.remove('has-panel');
        if (row) {
            row.classList.remove('is-open');
            if (moveFocus) { row.focus({ preventScroll: true }); keepInView(row); }
        }
    }

    // Scrolls the list only, never the whole page.
    function keepInView(row) {
        var top = row.offsetTop - list.offsetTop;
        if (top < list.scrollTop) list.scrollTop = top;
        else if (top + row.offsetHeight > list.scrollTop + list.clientHeight) list.scrollTop = top + row.offsetHeight - list.clientHeight;
    }

    function step(by) {
        var rows = $all('.row', list);
        if (!rows.length) return;
        var at = state.open !== null
            ? rows.findIndex(function (r) { return r.dataset.entry === String(state.open); })
            : rows.indexOf(document.activeElement);
        var next = rows[at === -1 ? 0 : Math.max(0, Math.min(rows.length - 1, at + by))];
        if (state.open !== null) { openEntry(Number(next.dataset.entry)); return; }
        next.focus({ preventScroll: true });
        keepInView(next);
    }

    function change(values) {
        Object.assign(state, values);
        closeEntry(false);
        draw();
    }

    // ---------- Raw file / Log Lens ----------

    var raw = $('[data-raw]', demo);
    raw.textContent = entries.map(function (e) { return e.raw; }).join('\n') + '\n';

    function setMode(mode) {
        demo.dataset.mode = mode;
        $all('[data-mode-set]', demo).forEach(function (b) { b.setAttribute('aria-pressed', String(b.dataset.modeSet === mode)); });
        demo.classList.remove('is-turning');
        void demo.offsetWidth; // start the animation again
        demo.classList.add('is-turning');
        if (mode === 'raw') raw.scrollTop = raw.scrollHeight * .45;
    }

    // ---------- Events ----------

    // The button that was clicked is gone after a redraw, so the keyboard goes to the list.
    function focusFirst() {
        var first = $('.row', list);
        if (first) first.focus({ preventScroll: true });
    }

    demo.addEventListener('click', function (event) {
        var hit = event.target.closest('button');
        if (!hit) return;
        stopIntro();
        var d = hit.dataset;
        if (d.modeSet) setMode(d.modeSet);
        else if (d.level) {
            change({ levels: d.level === 'all' ? [] : levelIsOn(d.level)
                ? state.levels.filter(function (l) { return l !== d.level; })
                : state.levels.concat(d.level) });
        }
        else if (d.range) change({ range: state.range === d.range ? null : d.range, bucket: null });
        else if (d.viewSet) change({ view: d.viewSet, key: null });
        else if (d.bucket) {
            change({ bucket: state.bucket === Number(d.bucket) ? null : Number(d.bucket), range: null });
            var again = $('[data-bucket="' + d.bucket + '"]', demo);
            if (again) again.focus({ preventScroll: true });
        }
        else if ('allTimes' in d) change({ bucket: null, range: null });
        else if ('askOpen' in d) openAsk();
        else if (d.entry) { if (state.open === Number(d.entry)) closeEntry(true); else openEntry(Number(d.entry)); }
        else if (d.key) change({ view: 'entries', key: d.key });
        else if ('back' in d) change({ view: 'groups', key: null });
        else if ('clear' in d) { search.value = ''; change({ search: '', levels: [], bucket: null, range: null, key: null, hidden: [] }); }
        else if ('close' in d) closeEntry(true);
        else if ('hideLike' in d) {
            change({ hidden: state.hidden.concat(entries[state.open].key), key: null });
            focusFirst();
        }
        else if ('showHidden' in d) { change({ hidden: [] }); focusFirst(); }
        else if (d.copyPart) copy(partText(entries[state.open], d.copyPart));
        else if ('copyEntry' in d) copy(entries[state.open].raw);
    });

    search.addEventListener('input', function () { change({ search: search.value }); });

    // ---------- How to search ----------

    var ask = document.getElementById('ask');
    var askAll = document.getElementById('ask-all');
    var askExact = document.getElementById('ask-exact');
    var askWithout = document.getElementById('ask-without');

    function pieces(text) { return text.match(/-?"[^"]+"|\S+/g) || []; }

    // What the three boxes come to, written the way the search box takes it.
    function asked() {
        var exact = askExact.value.replace(/"/g, '').trim();
        var without = pieces(askWithout.value)
            .filter(function (p) { return p.replace(/[-"]/g, '') !== ''; })
            .map(function (p) { return p.charAt(0) === '-' ? p : '-' + p; });
        return [askAll.value.trim(), exact ? '"' + exact + '"' : ''].concat(without)
            .filter(function (p) { return p !== ''; }).join(' ');
    }

    function showAsked() {
        $('[data-ask-result]', ask).hidden = asked() === '';
        $('[data-ask-text]', ask).textContent = asked();
    }

    function openAsk() {
        var all = [], exact = '', without = [];
        pieces(search.value).forEach(function (p) {
            if (p.length > 1 && p.charAt(0) === '-') without.push(p.slice(1));
            else if (!exact && /^".+"$/.test(p)) exact = p.slice(1, -1);
            else all.push(p);
        });
        askAll.value = all.join(' ');
        askExact.value = exact;
        askWithout.value = without.join(' ');
        showAsked();
        ask.returnValue = '';
        ask.showModal();
        askAll.focus();
    }

    ask.addEventListener('input', showAsked);
    ask.addEventListener('click', function (event) {
        if (event.target === ask || event.target.closest('[data-ask-cancel]')) ask.close();
    });
    ask.addEventListener('close', function () {
        if (ask.returnValue !== 'search') return;
        search.value = asked();
        change({ search: search.value });
    });

    // Shortcuts only work while the demo has the keyboard, so they never get in the way of the page.
    demo.addEventListener('keydown', function (event) {
        stopIntro();
        if (event.ctrlKey || event.metaKey || event.altKey || demo.dataset.mode !== 'lens') return;
        if (event.target === search) {
            if (event.key === 'Escape') focusFirst();
            return;
        }
        if (event.key === '/') { event.preventDefault(); closeEntry(false); search.focus(); search.select(); }
        else if (event.key === 'j') step(1);
        else if (event.key === 'k') step(-1);
        else if (event.key === 'g') {
            change({ view: state.view === 'groups' ? 'entries' : 'groups', key: null });
            focusFirst();
        }
        else if (event.key === 'Escape') closeEntry(true);
    });

    // ---------- Start ----------

    drawChips();
    draw();

    // Show the raw file for a moment, then bring it into focus. Any click or key stops this.
    var introTimer = null;
    function stopIntro() {
        clearTimeout(introTimer);
        introTimer = null;
        if (watcher) { watcher.disconnect(); watcher = null; }
    }
    var watcher = null;
    if ('IntersectionObserver' in window && window.matchMedia('(prefers-reduced-motion: no-preference)').matches) {
        setMode('raw');
        watcher = new IntersectionObserver(function (seen) {
            if (!seen[0].isIntersecting) return;
            watcher.disconnect();
            watcher = null;
            introTimer = setTimeout(function () { setMode('lens'); }, 1500);
        }, { threshold: .25 });
        watcher.observe(demo);
    }
})();
