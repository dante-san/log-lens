# Log Lens

[![Latest version](https://img.shields.io/packagist/v/laxmidhar/log-lens)](https://packagist.org/packages/laxmidhar/log-lens)
[![Total downloads](https://img.shields.io/packagist/dt/laxmidhar/log-lens)](https://packagist.org/packages/laxmidhar/log-lens)

A log viewer for Laravel that runs in the browser.

## Overview

Log Lens adds one page to your Laravel application for reading the files in `storage/logs`. It brings its own styles and scripts, so it does not affect your application's front end, and it needs no database or build step.

## Screenshots

![Log Lens showing a list of log entries](https://raw.githubusercontent.com/dante-san/log-lens/master/screenshot.png)

## Features

- Entries listed newest first, with time, level, message and details
- Filter by error, warning, info and debug, with a count for each
- Search within the open file
- Switch between log files, with the size of each
- Download, clear or upload a log file
- Address, middleware and page design can all be changed

## Status

Stable and published on [Packagist](https://packagist.org/packages/laxmidhar/log-lens). The whole file is loaded at once, so very large logs can be slow to open.

## Tech stack

| Part | Choice |
|---|---|
| Language | PHP 8.1 or newer |
| Framework | Laravel 10, 11 or 12 |
| Interface | Blade, plain CSS and JavaScript |

## Getting started

### Requirements

- PHP 8.1 or newer
- Laravel 10, 11 or 12

### Install

```bash
composer require laxmidhar/log-lens
php artisan vendor:publish --tag=loglens-assets
```

Open `/logs` in your application.

Before using it on a public site, read [Security](#security).

## Configuration

Publish the settings file:

```bash
php artisan vendor:publish --tag=loglens-config
```

This creates `config/loglens.php`:

| Setting | Default | Purpose |
|---|---|---|
| `route_prefix` | `logs` | Address of the viewer, for example `admin/logs` |
| `middleware` | `['web']` | Middleware used on every Log Lens route |
| `chunk_size` | `8192` | Not used in this version |
| `max_entries` | `500` | Not used in this version |

To change the page itself, publish the view and edit it in `resources/views/vendor/loglens/`:

```bash
php artisan vendor:publish --tag=loglens-views
```

## Security

Log Lens has no login of its own, and log files often hold private data. With the default settings, anyone who can reach the page can read, download, clear and upload log files.

Always limit access in production by adding middleware in `config/loglens.php`:

```php
'middleware' => ['web', 'auth'],
```

`auth` lets in every signed-in user. To allow only some of them, add a gate or role check as well.

## License

MIT License. Copyright [Laxmidhar Maharana](https://github.com/dante-san).
