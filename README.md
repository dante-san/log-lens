# Log Lens

[![Latest version](https://img.shields.io/packagist/v/laxmidhar/log-lens)](https://packagist.org/packages/laxmidhar/log-lens)
[![Total downloads](https://img.shields.io/packagist/dt/laxmidhar/log-lens)](https://packagist.org/packages/laxmidhar/log-lens)
[![Tests](https://github.com/dante-san/log-lens/actions/workflows/tests.yml/badge.svg)](https://github.com/dante-san/log-lens/actions/workflows/tests.yml)

A fast, good-looking log viewer for Laravel. One page, no database, no build step.

![Log Lens showing a list of log entries](https://raw.githubusercontent.com/dante-san/log-lens/master/screenshot.png)

## Features

- Newest entries first, with level, time, message and the exception class and line
- Click an entry to see the full message, extra details and stack trace in a side panel
- Every entry has its own link you can share
- Filter by any of the 8 log levels, with a count for each
- Search messages and stack traces, and pick a date; matches are highlighted
- Reads large files quickly and with little memory
- Light and dark theme, follows your system setting
- Works with the keyboard: `/` search, `j` `k` move, `Enter` open, `?` all shortcuts
- Download, upload or empty a log file (each can be turned off)
- Optional login check with a gate or a callback, and a warning when the page is open to everyone in production
- Laravel 10, 11, 12 and 13

## Install

```bash
composer require laxmidhar/log-lens
```

Open `/logs` in your app. That's it — styles and scripts are served by the package, nothing to publish.

**Before using it on a live site, read [Security](#security).**

## Security

Log files often hold private data. With the default settings, anyone who can reach the page can read, download, empty and upload log files. Pick one of these:

**1. Middleware** — in `config/loglens.php`:

```php
'middleware' => ['web', 'auth'],
```

**2. A gate** — only users the gate allows can open the page:

```php
// config/loglens.php
'gate' => 'viewLogLens',

// app/Providers/AppServiceProvider.php, in boot()
Gate::define('viewLogLens', fn ($user) => $user->is_admin);
```

**3. A callback** — for anything else:

```php
// app/Providers/AppServiceProvider.php, in boot()
\Laxmidhar\LogLens\LogLens::auth(fn ($request) => $request->user()?->is_admin);
```

You can also turn off uploads and emptying files (`allow_upload`, `allow_clear`), or turn the whole page off with `LOGLENS_ENABLED=false`.

When the app runs in production and none of these are set, Log Lens shows a warning at the top of the page.

> Version 2.0 will only open the page on your local machine unless a gate or callback allows it.

## Configuration

Publish the settings file:

```bash
php artisan vendor:publish --tag=loglens-config
```

| Setting | Default | What it does |
|---|---|---|
| `enabled` | `true` | Set `LOGLENS_ENABLED=false` to remove the page |
| `route_prefix` | `logs` | Address of the page, for example `admin/logs` |
| `middleware` | `['web']` | Middleware on every Log Lens route |
| `gate` | `null` | Name of a gate that must allow the user |
| `max_entries` | `500` | Entries on each page |
| `allow_upload` | `true` | Show the Upload button |
| `upload_max_kb` | `10240` | Largest file that can be uploaded, in kilobytes |
| `allow_clear` | `true` | Show the Empty file button |
| `production_warning` | `true` | Warn when the page is open to everyone in production |
| `cache_ttl` | `0` | Seconds to keep parsed pages in your cache; `0` turns it off |

To change the page itself, publish the views and edit them in `resources/views/vendor/loglens/`:

```bash
php artisan vendor:publish --tag=loglens-views
```

## Upgrading from 1.0

Run `composer update laxmidhar/log-lens`. Nothing else is needed:

- Your published config keeps working. New settings use their defaults.
- If you published the 1.0 view, it keeps working, but you won't see the new design. Delete `resources/views/vendor/loglens` to get it.
- You can delete `public/vendor/loglens`. The new page loads its files from the package.
- Old links like `/logs?file=laravel.log&level=error&page=2` still work.

## Requirements

- PHP 8.1 or newer
- Laravel 10, 11, 12 or 13

## Testing

```bash
composer install
./vendor/bin/pest --parallel --processes=4
```

## License

MIT. Copyright [Laxmidhar Maharana](https://github.com/dante-san). Icons from [Lucide](https://lucide.dev) (ISC).
