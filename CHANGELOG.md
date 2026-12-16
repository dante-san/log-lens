# Changelog

## 1.3.0 — unreleased

Nothing in this release breaks 1.x setups. Links like `?file=laravel.log` still work, and a plain file name still finds a file in a subfolder when only one has that name.

### Added
- **Per page** dropdown above the list: 25, 50, 100, 250 or 500 entries (`?per_page=`). The `max_entries` setting is the default and is always one of the choices.
- A loading bar and a "Reading laravel.log…" message while the next page is read, so big files no longer look stuck.
- Entry details open beside the list on wide screens instead of covering it. `j` / `k` move through the list while the details follow, and `Esc` closes them.
- **Compact / Full** switch above the list (`v`). Full shows each entry's details and the first steps of your own code under it, like 1.0 did. The choice is remembered.
- **Subfolders**: files in `storage/logs/daily` and other folders inside `storage/logs` are listed, grouped by folder. Settings: `subfolders`, `subfolder_depth`, `max_files`.
- **More folders**: the `paths` setting reads other folders too, such as `/var/log/nginx`, each with its own label.
- **More log formats**, picked from each file's first lines: JSON (Monolog and others), Nginx and Apache access logs, Nginx error logs, Apache error logs, and PHP / PHP-FPM error logs. Add your own with the `formats` setting and `Laxmidhar\LogLens\Formats\LogFormat`.
- **JSON API**: `api/files`, `api/entries`, `api/entries/{offset}`, `api/groups` and `api/stats`. Settings: `api`, `api_middleware`.
- `php artisan loglens:install` copies the settings file and explains how to add a login.
- `php artisan loglens:clear` empties one log file, or all of them with `--all`.
- All page text can be translated (`lang/en/ui.php`, `lang/en/messages.php`, publish tag `loglens-lang`). The page uses the app's locale.
- Each entry now has `raw` (its first line as written) and `format` keys.

### Changed
- Rotated files such as `access.log.1` are listed.
- "Download these results" writes entries exactly as they were in the file.
- The clear, download and delete routes also take `?file=`, for files in subfolders. `delete/{file}` became `delete/{file?}`.
- `LogParser::enrich()` and `LogParser::toText()` hand off to the file's format.

## 1.2.0 — unreleased

Nothing in this release breaks 1.0 or 1.1 setups. Old links with `?date=` still work and are turned into a from / to range.

### Added
- **Grouped view**: entries with the same message (numbers, ids and quoted values left out) are counted together, with first and last time seen. Click a group to see its entries.
- **Timeline**: a bar chart of entries per hour, 6 hours, day or month, split into errors, warnings and the rest. Click a bar to see only that time.
- **Live**: turn it on and new entries show up at the top without reloading. Follows the current level and search. `GET {prefix}/tail` returns them.
- **Stack trace view**: each step on its own line, your own code marked, vendor steps folded together.
- **Open in editor** links for the exception and every stack step (`editor` setting: phpstorm, vscode, cursor, sublime, zed and more), with path mapping for Docker and remote servers.
- Search: all words must match, `-word` leaves entries out, `"two words"` matches exactly, and a Pattern box for regular expressions. A broken pattern shows a message instead of an error page.
- From and To time filters, in place of the single date box.
- Download only the entries that match your filters (More → Download these results).
- Delete a log file (More → Delete file), with a confirm step. Follows `allow_clear` unless `allow_delete` is set.
- Shortcuts: `g` switches between all entries and grouped, `l` turns Live on or off.
- Settings: `allow_delete`, `editor`, `editor_remote_path`, `editor_local_path`, `live_interval`.

### Changed
- Upload, Empty file and Delete file moved into a More menu.
- The entry panel is drawn by the server (`GET {prefix}/entry` now also returns `html`). The `entry` JSON is unchanged.
- Grouping only runs on the grouped view or a group link, so normal pages stay as fast as 1.1.

## 1.1.0 — unreleased

Nothing in this release breaks 1.0 setups: config keys, route names, URLs, publish tags and the variables passed to the view are unchanged.

### Added
- Laravel 13 support.
- New page design with light and dark themes, level chips, a side panel for each entry, keyboard shortcuts and a shareable link per entry.
- Exception class and line shown in the list; extra JSON details and the stack trace shown apart in the side panel.
- All 8 log levels (emergency, alert, critical, notice as well as error, warning, info, debug) are counted and can be filtered.
- Timestamps with fractions of a second and time zones (`2026-02-23T11:07:15.123456+00:00`) are read.
- `gate` setting and `LogLens::auth()` callback to limit who can open the page.
- `enabled`, `allow_upload`, `allow_clear`, `production_warning` and `cache_ttl` settings.
- A warning on the page when it is open to everyone in production.
- `GET {prefix}/entry` returns one entry as JSON.
- Tests and a CI matrix for PHP 8.1–8.4 and Laravel 10–13.

### Changed
- The log file is read once per page load instead of three times; about 2.5× faster on large files, with flat memory use.
- Pages show a short list of page numbers instead of a link for every page.
- Styles, scripts and images are served by the package. Publishing assets is no longer needed.
- The page no longer loads Lucide (700 KB) or SweetAlert2.
- Stack trace lines keep their indentation.

### Fixed
- Opening `/logs` no longer creates `storage/logs/laravel.log`.
- Clear and download only work on the `.log` and `.txt` files the page lists, not on other files in `storage/logs`.
- The upload button accepts `.txt` files, matching what the server allows.
- Ctrl+F and Ctrl+R work normally again.
- Level badges meet colour contrast guidelines.
- `vendor/` and `composer.lock` are no longer shipped inside the package.

### Deprecated (removed in 2.0)
- `chunk_size` setting (unused).
- `public/css/style.css`, `public/css/sweetalert2.min.css`, `public/js/lucide.min.js`, `public/js/sweetalert2.min.js` and the extra font files. They stay for views published from 1.0.
- 2.0 will open the page only on local machines unless a gate or callback allows it, and will turn uploads off by default.

## 1.0.3 — 2026-02-23

First stable release line.
