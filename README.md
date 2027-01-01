# Log Lens

[![Latest version](https://img.shields.io/packagist/v/laxmidhar/log-lens)](https://packagist.org/packages/laxmidhar/log-lens)
[![Total downloads](https://img.shields.io/packagist/dt/laxmidhar/log-lens)](https://packagist.org/packages/laxmidhar/log-lens)
[![Tests](https://github.com/dante-san/log-lens/actions/workflows/tests.yml/badge.svg)](https://github.com/dante-san/log-lens/actions/workflows/tests.yml)
[![PHP](https://img.shields.io/packagist/dependency-v/laxmidhar/log-lens/php)](https://packagist.org/packages/laxmidhar/log-lens)
[![License](https://img.shields.io/packagist/l/laxmidhar/log-lens)](LICENSE)

**A fast, good-looking log viewer for Laravel.** One page, no database, no build step. Install it and open `/logs`.

**[Try the live demo](https://dante-san.github.io/log-lens/)**

![Log Lens: the list of entries with the details of one error open beside it](https://raw.githubusercontent.com/dante-san/log-lens/master/screenshots/dark.png)

## Why Log Lens

- **See what matters first.** Newest entries on top, colored by level, with the exception class and line right in the list.
- **Find it fast.** Search messages and stack traces, filter by level and time, or click a bar in the timeline.
- **Understand errors.** Readable stack traces with your own code marked, and links that open the right line in your editor.
- **Spot the noise.** The grouped view turns 3,000 copies of the same error into one row with a count.
- **Nothing to set up.** No database, no queue, no npm. Styles and scripts are served by the package.

## Contents

- [Features](#features)
- [Requirements](#requirements)
- [Install](#install)
- [Security](#security)
- [Configuration](#configuration)
- [Using it](#using-it): [Search](#search), [Keyboard](#keyboard), [Open in editor](#open-in-editor), [Folders](#folders), [Log formats](#log-formats), [Big files](#big-files)
- [For developers](#for-developers): [JSON API](#json-api), [Command line](#command-line), [Translations](#translations), [Custom views](#custom-views)
- [Upgrading](#upgrading)
- [Testing](#testing) · [Contributing](#contributing) · [Changelog](#changelog) · [License](#license)

## Features

**Read and find**
- Newest entries first, with level, time, message, and the exception class and line
- Search messages, extra details and stack traces: leave words out, match exact words, or use a pattern
- Filter by one or more of the 8 log levels, with a count for each, and by a from / to time or a quick time like "Last hour"
- **Hide entries like this**: take a noisy message out of the list with one click
- Pick how many entries each page shows: 25, 50, 100, 250 or 500
- **Compact / Full** rows: Full shows the details and the first steps of your own code under every entry, so you can scan without clicking
- Works with the keyboard, see [Keyboard](#keyboard)
- Light and dark theme, following your system setting

**Understand errors**
- Click an entry to see the full message, extra details and a readable stack trace, with your own code marked and vendor steps folded. On wide screens it opens beside the list, so you keep your place
- **Open in editor** links for every stack step (PhpStorm, VS Code, Cursor, Sublime, Zed and more)
- **Grouped view**: the same error 3,000 times shows up once, with a count and when it was first and last seen
- **Timeline** of entries over time, split into errors and warnings; click a bar to see only that time
- **Live**: new entries show up at the top while you watch
- Every entry has its own link you can share

**Files**
- **Many folders**: subfolders like `storage/logs/daily`, and other folders such as `/var/log/nginx`
- **More than Laravel logs**: JSON logs, Nginx and Apache access and error logs, and PHP / PHP-FPM error logs, picked out on their own
- Download a whole file or only the entries you filtered; upload, empty or delete a file (each can be turned off)
- **Big files open right away**: a 600 MB log shows its newest entries in a split second, see [Big files](#big-files)

**For developers**
- **JSON API** for files, entries, groups and counts
- Commands to set up, empty, clean up and count log files, see [Command line](#command-line)
- Add your own log formats
- Every word on the page can be translated

| Light theme | Grouped view | Full rows |
|---|---|---|
| ![Light theme](https://raw.githubusercontent.com/dante-san/log-lens/master/screenshots/light.png) | ![Grouped view with the timeline](https://raw.githubusercontent.com/dante-san/log-lens/master/screenshots/grouped.png) | ![Full rows showing details under each error](https://raw.githubusercontent.com/dante-san/log-lens/master/screenshots/full-rows.png) |

## Requirements

- PHP 8.1 or newer
- Laravel 10, 11, 12 or 13

## Install

```bash
composer require laxmidhar/log-lens
```

Open `/logs` in your app. That's it.

To copy the settings file and see how to add a login, run:

```bash
php artisan loglens:install
```

> [!IMPORTANT]
> Log files often hold private data. **Read [Security](#security) before using Log Lens on a live site.**

## Security

With the default settings, anyone who can reach the page can read, download, empty and upload log files. Pick one of these:

**1. Middleware**, in `config/loglens.php`:

```php
'middleware' => ['web', 'auth'],
```

**2. A gate**: only users the gate allows can open the page:

```php
// config/loglens.php
'gate' => 'viewLogLens',

// app/Providers/AppServiceProvider.php, in boot()
Gate::define('viewLogLens', fn ($user) => $user->is_admin);
```

**3. A callback**, for anything else:

```php
// app/Providers/AppServiceProvider.php, in boot()
\Laxmidhar\LogLens\LogLens::auth(fn ($request) => $request->user()?->is_admin);
```

You can also turn off uploads, emptying and deleting files (`allow_upload`, `allow_clear`, `allow_delete`), or turn the whole page off with `LOGLENS_ENABLED=false`.

When the app runs in production and none of these are set, Log Lens shows a warning at the top of the page.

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
| `max_entries` | `500` | Entries on each page by default. People can also pick 25, 50, 100, 250 or 500 above the list |
| `allow_upload` | `true` | Show the Upload button |
| `upload_max_kb` | `10240` | Largest file that can be uploaded, in kilobytes. PHP's own upload limit counts too |
| `allow_clear` | `true` | Show the Empty file button |
| `allow_delete` | `null` | Show the Delete file button; `null` follows `allow_clear` |
| `production_warning` | `true` | Warn when the page is open to everyone in production |
| `cache_ttl` | `0` | Seconds to keep read pages in your cache; `0` turns it off |
| `index_after_mb` | `20` | Files this big (in MB) or bigger use a saved index, see [Big files](#big-files); `0` uses it for every file |
| `index_path` | `null` | Folder for the saved index; `null` means `storage/framework/cache/loglens` |
| `editor` | `null` | Editor for "open in editor" links (`LOGLENS_EDITOR`), see [Open in editor](#open-in-editor) |
| `editor_remote_path` | `null` | App folder as written in the logs, for example `/var/www/html` |
| `editor_local_path` | `null` | The same folder on your machine |
| `live_interval` | `5` | Seconds between Live checks; `0` hides the Live button |
| `paths` | `null` | Folders to read; `null` means `storage/logs`. See [Folders](#folders) |
| `subfolders` | `true` | Also read folders inside those folders |
| `subfolder_depth` | `3` | How many folders deep to look |
| `max_files` | `1000` | Most files listed, newest first |
| `formats` | all built in | Log formats to try, see [Log formats](#log-formats) |
| `api` | `true` | Turn the [JSON API](#json-api) on or off |
| `api_middleware` | `null` | Middleware for the API only; `null` uses `middleware` |

## Using it

### Search

Type words in the search box, or click **How to search** next to it. The pop-up has a box for words to find, a box for exact text and a box for what to leave out, and writes the search for you.

| You type | You get |
|---|---|
| `payment failed` | Entries that have both words |
| `payment -retry` | Entries with "payment" but not "retry" |
| `"payment failed"` | The exact words, in that order |
| `timeout\|refused` in the **Pattern** tab of the pop-up | Entries that match the regular expression |

Search looks at the message, the extra details and the stack trace. Click From or To for a calendar with a time, pick Last hour, Today or Last 7 days, or click a bar in the timeline.

Level chips turn on and off, so you can see errors and warnings together. **All** clears them.

To get a noisy message out of the way, open one of its entries and click **Hide entries like this**. The line above the list shows how many messages are hidden and brings them back. You can hide up to 20, and they are part of the link, so a shared link hides them too.

### Keyboard

| Key | Does |
|---|---|
| `/` | Go to search |
| `j` / `k` | Next / previous entry |
| `Enter` | Open entry |
| `Esc` | Close |
| `[` / `]` | Newer / older page |
| `g` | Switch between all entries and grouped |
| `l` | Turn Live on or off |
| `v` | Compact or Full rows |
| `t` | Switch light / dark |
| `?` | Show all shortcuts |

### Open in editor

Set the editor in `.env`:

```env
LOGLENS_EDITOR=phpstorm
```

Choices: `phpstorm`, `idea`, `vscode`, `vscodium`, `cursor`, `windsurf`, `zed`, `sublime`, `atom`, `nova`.

If the app runs in Docker or on another server, the paths in the logs won't match your machine. Tell Log Lens how to swap them:

```env
LOGLENS_REMOTE_PATH=/var/www/html
LOGLENS_LOCAL_PATH=/Users/you/code/my-app
```

### Folders

Log Lens reads `storage/logs` and the folders inside it, so `storage/logs/daily/laravel-2026-03-01.log` shows up under "daily" in the file list. Only `.log` and `.txt` files are shown, plus rotated copies like `access.log.1`. Hidden folders are skipped.

To read other folders too, list them in `config/loglens.php`. Labels are optional:

```php
'paths' => [
    'App' => storage_path('logs'),
    'Nginx' => '/var/log/nginx',
    'PHP' => '/var/log/php',
],
```

The first folder is where uploads go. Make sure the web server user can read the others.

### Log formats

Log Lens looks at the first lines of each file and picks the format that fits:

| Format | Example |
|---|---|
| Laravel | `[2026-03-01 10:00:00] local.ERROR: Something broke {"exception":"..."}` |
| JSON | `{"message":"Order failed","level_name":"ERROR","datetime":"2026-03-01T10:00:00+00:00","context":{}}` |
| Access log (Nginx, Apache) | `203.0.113.9 - - [01/Mar/2026:10:00:00 +0000] "GET /users/42 HTTP/1.1" 404 153 "-" "curl/8.0"` |
| Nginx error log | `2026/03/01 10:00:00 [error] 12#12: *3 connect() failed, client: 203.0.113.9` |
| Apache error log | `[Sun Mar 01 10:00:00 2026] [core:error] [pid 1234] AH00124: Request exceeded the limit` |
| PHP / PHP-FPM | `[01-Mar-2026 10:00:00 UTC] PHP Fatal error:  Uncaught RuntimeException: Boom in /app/a.php:12` |

In access logs, 5xx answers count as errors and 4xx as warnings.

To add your own format, write a class that extends `Laxmidhar\LogLens\Formats\AbstractFormat` and add it to `formats`:

```php
class PipeFormat extends \Laxmidhar\LogLens\Formats\AbstractFormat
{
    public function name(): string { return 'pipe'; }
    public function label(): string { return 'Pipe'; }

    // "2026-03-01 10:00:00|ERROR|Disk full"
    public function start(string $line): ?array
    {
        $parts = explode('|', $line, 3);
        if (count($parts) !== 3) {
            return null; // not the first line of an entry
        }

        return ['timestamp' => $parts[0], 'level' => $this->level($parts[1]), 'message' => $parts[2]];
    }
}
```

### Big files

Files bigger than `index_after_mb` (20 MB) show their newest entries right away. The counts, page numbers, timeline and groups fill in a moment later, while you already read.

To do this, Log Lens saves a small index of the file in `storage/framework/cache/loglens`: how many entries of each level there are, per hour, and where every 256th entry starts. The first visit reads the whole file once (about 20 seconds for 600 MB, using under 10 MB of memory). After that, only the lines added since the last visit are read, so every page, level, group and time range opens in a split second.

The index is safe to delete; it is built again on the next visit. A file that was emptied or replaced is noticed and counted again.

## For developers

### JSON API

The API uses the same middleware and login check as the page. Set `api_middleware` to use something else, like `['api', 'auth:sanctum']`.

| Address | What you get |
|---|---|
| `GET /logs/api/files` | Every log file with its id, folder, size, last change and format |
| `GET /logs/api/entries?file=laravel.log` | Entries, newest first. Takes `page`, `per_page` (up to 1000) and the same filters as the page: `level`, `search`, `regex`, `from`, `to`, `group`, `hide`. `level` and `hide` take several values with commas: `level=error,critical` |
| `GET /logs/api/entries/{offset}?file=laravel.log` | One entry |
| `GET /logs/api/groups?file=laravel.log` | Grouped messages with counts and first and last time seen |
| `GET /logs/api/stats?file=laravel.log` | Counts per level and the timeline |

Leave out `file` to use the newest file. Use the `id` from `/api/files` for files in subfolders or other folders.

### Command line

```bash
php artisan loglens:install            # copy the settings file and show how to add a login
php artisan loglens:clear              # empty laravel.log (asks first)
php artisan loglens:clear worker.log   # empty another file
php artisan loglens:clear --all        # empty every log file Log Lens shows
php artisan loglens:prune              # delete log files that have not changed for 30 days (asks first)
php artisan loglens:prune --days=7     # the same, for 7 days
php artisan loglens:prune --dry-run    # only list them, delete nothing
php artisan loglens:stats              # count the entries per level in the newest file
php artisan loglens:stats worker.log   # the same for another file
```

Add `--force` to `clear` or `prune` to skip the question, for example in a scheduled task:

```php
Schedule::command('loglens:prune --days=14 --force')->daily();
```

`loglens:prune` only looks in the first folder, which is `storage/logs` unless you changed `paths`. Add `--all-folders` to clean up the other folders too.

### Translations

All text on the page comes from `lang/en/ui.php` and `lang/en/messages.php`. To translate it, copy them into your app:

```bash
php artisan vendor:publish --tag=loglens-lang
```

Then copy `lang/vendor/loglens/en` to `lang/vendor/loglens/de` (or your language) and change the text. Log Lens uses your app's locale.

### Custom views

To change the page itself, publish the views and edit them in `resources/views/vendor/loglens/`:

```bash
php artisan vendor:publish --tag=loglens-views
```

Published views don't get new features when you update, so only publish them if you need to.

## Upgrading

From any older version, run `composer update laxmidhar/log-lens`. Nothing else is needed:

- Your published config keeps working. New settings use their defaults.
- If you published the 1.0 view, it keeps working, but you won't see the new design. Delete `resources/views/vendor/loglens` to get it.
- You can delete `public/vendor/loglens`. The page now loads its files from the package.
- Old links like `/logs?file=laravel.log&level=error&page=2` still work. A `date=` link becomes a from / to range for that day.

## Testing

```bash
composer install
./vendor/bin/pest --parallel --processes=4
```

## Contributing

Bug reports and pull requests are welcome on [GitHub](https://github.com/dante-san/log-lens). Please run the tests before opening a pull request, and keep page text short and plain.

## Changelog

See [CHANGELOG.md](CHANGELOG.md) for what changed in each version.

## License

MIT. Copyright [Laxmidhar Maharana](https://github.com/dante-san). Icons from [Lucide](https://lucide.dev) (ISC).
