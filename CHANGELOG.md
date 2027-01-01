# Changelog

## 1.5.2 — 2027-01-01

Fixes found by feeding Log Lens broken logs, odd addresses and files it may not write to. Nothing to change in your app.

### Fixed: error pages
- Logs with broken bytes no longer break the entry panel or the API. Access logs often have these, from port scanners.
- JSON logs with values of an unexpected kind no longer break the page.
- Made-up addresses such as `?search[]=a`, a huge page number or a date that does not exist no longer end in an error.
- Emptying or deleting a file the website may not write to now says so.

### Fixed: wrong or missing entries
- The exception and stack trace are found when Laravel adds values from its Context feature, and when the message has several lines, as with SQL errors.
- The newest files are always listed. With more than `max_files` files, new ones could be missing from the list.
- Search finds words in any language, in capitals or not. Pattern search also looks at entries with broken bytes.
- The timeline no longer loses entries when the clock changes at midnight, as in Egypt and Chile. One entry without a real time no longer hides the whole timeline, and the bars use the full height.
- Node loggers (pino, bunyan): level 50 is an error, not debug. Times in tiny parts of a second and dates from Monolog 1 are read too.
- The first entry of a file that starts with a byte order mark, entries from channels with a dot in the name, and files with two dots in the name are shown.
- `[]` that Monolog adds for empty values is left out of the message.

### Fixed: page
- Live never adds the same entries twice on a slow connection, and says so when it stops working, for example after you were signed out.
- Big files no longer say "Counting" forever when the count fails, and long searches in them are not cut off by PHP's time limit.
- Real logs that look like another type, such as JSON, can be uploaded. Files that are not text are refused. The page shows PHP's own upload limit when that is lower than `upload_max_kb`.

### Changed
- Emptying or deleting a file also removes its saved counts, which hold messages from the log.
- A visit limit (`throttle`) no longer counts as a login check, so the "open to everyone" warning shows.
- Uploaded files get a name without dots, except the one before `log` or `txt`.
- Saved counts of big files are made again once after this update.

## 1.5.1 — 2027-01-01

### Changed
- **Searching is easier to understand.** The line of rules under the search box is gone. A **How to search** button opens a pop-up with a box for words to find, a box for exact text and a box for what to leave out, each with an example. It also shows what to type if you want to write it yourself.
- **From and To have their own calendar** in place of the browser's date box, with the days between the two marked. It works with the keyboard and needs no outside library. Without JavaScript the browser's date box still shows.
- Pattern search moved from the tick box under the search field to the **Pattern** tab in that pop-up. The page says so when it is on, and old links with `regex=1` still work.

## 1.5.0 — 2027-01-01

Nothing in it breaks 1.0, 1.3 or 1.4 setups. Old links keep working.

### Added
- **Pick several levels.** Level chips turn on and off, so you can see errors and warnings together (`?level=error,warning`). **All** clears them. Going from only errors to only warnings now takes two clicks.
- **Hide entries like this.** A button in the entry details hides every entry with the same message. A line above the list says how many messages are hidden and brings them back. Up to 20 messages, kept in the link (`?hide=`).
- **Quick times**: Last hour, Today and Last 7 days next to From and To.
- **Copy buttons** on the message, the extra details and the stack trace.
- `php artisan loglens:prune` deletes log files that have not changed for 30 days (or `--days=`). It asks first, and only looks in the first folder unless you add `--all-folders`.
- `php artisan loglens:stats` shows how many entries of each level a file has.
- The API takes several levels and `hide` too.

### Fixed
- Live showed new entries from every group while one group was open.
- Live now says so when some new entries were left out because too many arrived at once.
- The timeline text could not be translated.

### Changed
- Live reads a limited amount at a time, so a log that grows very fast can't slow the page down.
- A search pattern that takes far too much work stops sooner.

## 1.4.0 — 2026-12-17

Nothing in it breaks 1.0 or 1.3 setups.

### Added
- **Big files open right away.** Files over 20 MB show their newest entries in a split second. Counts, page numbers, the timeline and groups fill in a moment later.
- A small saved index per file (`storage/framework/cache/loglens`) with counts per level and hour and the place of every 256th entry. Later visits only read what was added, so any page, level, group or time range opens at once, even in a 600 MB file. A file that was emptied or replaced is counted again.
- `index_after_mb` and `index_path` settings.
- `LogParser::page()` and `LogParser::entriesBackward()`.

### Fixed
- Tests failed on Linux because the test fixtures folder name did not match its namespace.
- The test run on GitHub could not install Laravel 10 and 11, which Composer now blocks because of security notices. The package itself still supports them.

## 1.3.0 — 2026-12-17

The first release since 1.0.3, with a new design and many new features. Nothing in it breaks 1.0 setups: config keys, route names, links, publish tags and the variables passed to the view still work. Old links with `?date=` are turned into a from / to range.

### Added

**Page**
- New design with light and dark themes, level chips, keyboard shortcuts and a link you can share for each entry.
- Entry details open beside the list on wide screens and over it on small ones. `j` / `k` move through the list while the details follow, and `Esc` closes them.
- **Compact / Full** switch above the list (`v`). Full shows each entry's details and the first steps of your own code under it, like 1.0 did. The choice is remembered.
- **Per page** dropdown above the list: 25, 50, 100, 250 or 500 entries (`?per_page=`). The `max_entries` setting is the default and is always one of the choices.
- A loading bar and a "Reading laravel.log…" message while the next page is read, so big files no longer look stuck.
- Exception class and line shown in the list; extra JSON details and the stack trace shown apart in the details.
- **Stack trace view**: each step on its own line, your own code marked, vendor steps folded together.
- **Open in editor** links for the exception and every stack step (`editor` setting: phpstorm, vscode, cursor, sublime, zed and more), with path mapping for Docker and remote servers.
- **Grouped view**: entries with the same message (numbers, ids and quoted values left out) are counted together, with first and last time seen. Click a group to see its entries.
- **Timeline**: a bar chart of entries per hour, 6 hours, day or month, split into errors, warnings and the rest. Click a bar to see only that time.
- **Live**: turn it on and new entries show up at the top without reloading. Follows the current level and search.
- Shortcuts: `/` search, `j` `k` move, `Enter` open, `[` `]` pages, `g` grouped, `l` Live, `v` rows, `t` theme, `?` all shortcuts.

**Finding things**
- All 8 log levels (emergency, alert, critical, notice as well as error, warning, info, debug) are counted and can be filtered.
- Search: all words must match, `-word` leaves entries out, `"two words"` matches exactly, and a Pattern box for regular expressions. A broken pattern shows a message instead of an error page.
- From and To time filters, in place of the single date box.
- Timestamps with fractions of a second and time zones (`2026-02-23T11:07:15.123456+00:00`) are read.

**Files**
- **Subfolders**: files in `storage/logs/daily` and other folders inside `storage/logs` are listed, grouped by folder. Settings: `subfolders`, `subfolder_depth`, `max_files`.
- **More folders**: the `paths` setting reads other folders too, such as `/var/log/nginx`, each with its own label.
- **More log formats**, picked from each file's first lines: JSON (Monolog and others), Nginx and Apache access logs, Nginx error logs, Apache error logs, and PHP / PHP-FPM error logs. Add your own with the `formats` setting and `Laxmidhar\LogLens\Formats\LogFormat`.
- Rotated files such as `access.log.1` are listed.
- Download only the entries that match your filters (More → Download these results), written exactly as they were in the file.
- Delete a log file (More → Delete file), with a confirm step. Follows `allow_clear` unless `allow_delete` is set.

**Security**
- `gate` setting and `LogLens::auth()` callback to limit who can open the page.
- A warning on the page when it is open to everyone in production.
- `enabled`, `allow_upload`, `allow_clear` and `production_warning` settings.

**For developers**
- Laravel 13 support.
- **JSON API**: `api/files`, `api/entries`, `api/entries/{offset}`, `api/groups` and `api/stats`. Settings: `api`, `api_middleware`.
- `GET {prefix}/entry` returns one entry as JSON, with the details panel as `html`. `GET {prefix}/tail` returns entries written since a byte position, for Live.
- `php artisan loglens:install` copies the settings file and explains how to add a login.
- `php artisan loglens:clear` empties one log file, or all of them with `--all`.
- All page text can be translated (`lang/en/ui.php`, `lang/en/messages.php`, publish tag `loglens-lang`). The page uses the app's locale.
- Each entry now has `raw` (its first line as written) and `format` keys.
- `cache_ttl`, `editor`, `editor_remote_path`, `editor_local_path` and `live_interval` settings.
- Tests and a CI matrix for PHP 8.1–8.4 and Laravel 10–13.

### Changed
- The log file is read once per page load instead of three times; about 2.5× faster on large files, with flat memory use. Grouping only runs on the grouped view or a group link.
- Pages show a short list of page numbers instead of a link for every page.
- Upload, Empty file and Delete file moved into a More menu.
- Styles, scripts and images are served by the package. Publishing assets is no longer needed.
- The page no longer loads Lucide (700 KB) or SweetAlert2.
- Stack trace lines keep their indentation.
- The clear, download and delete routes also take `?file=`, for files in subfolders. `delete/{file}` became `delete/{file?}`.
- `LogParser::enrich()` and `LogParser::toText()` hand off to the file's format.

### Fixed
- Opening `/logs` no longer creates `storage/logs/laravel.log`.
- Clear and download only work on the `.log` and `.txt` files the page lists, not on other files in `storage/logs`.
- The upload button accepts `.txt` files, matching what the server allows.
- Ctrl+F and Ctrl+R work normally again.
- Level badges meet colour contrast guidelines.
- `vendor/` and `composer.lock` are no longer shipped inside the package.

### Deprecated
- `chunk_size` setting (unused).
- `public/css/style.css`, `public/css/sweetalert2.min.css`, `public/js/lucide.min.js`, `public/js/sweetalert2.min.js` and the extra font files. They stay for views published from 1.0.

## 1.0.3 — 2026-02-23

First stable release line.
