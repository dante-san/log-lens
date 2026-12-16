# Changelog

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
