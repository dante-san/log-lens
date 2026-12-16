<?php

return [

    /*
    | Turn the viewer on or off. When false no Log Lens routes are registered.
    */
    'enabled' => env('LOGLENS_ENABLED', true),

    /*
    | Address of the viewer, for example "admin/logs".
    */
    'route_prefix' => 'logs',

    /*
    | Middleware used on every Log Lens page. Add a login before using it on a live site:
    | 'middleware' => ['web', 'auth'],
    */
    'middleware' => ['web'],

    /*
    | Name of a gate that must allow the signed-in user, for example 'viewLogLens'.
    | Define it in your AuthServiceProvider / AppServiceProvider:
    |     Gate::define('viewLogLens', fn ($user) => $user->is_admin);
    | null means no gate check. You can also call LogLens::auth(fn ($request) => ...) instead.
    */
    'gate' => null,

    /*
    | Entries shown on each page.
    */
    'max_entries' => 500,

    /*
    | Let people upload a log file from their computer into storage/logs.
    */
    'allow_upload' => true,

    /*
    | Largest log file that can be uploaded, in kilobytes.
    */
    'upload_max_kb' => 10240,

    /*
    | Let people empty a log file from the page.
    */
    'allow_clear' => true,

    /*
    | Show a warning at the top of the page when it is open to everyone on a production site.
    */
    'production_warning' => true,

    /*
    | Seconds to keep parsed results in your cache store. 0 turns caching off.
    | The cache key includes the file size and change time, so new log lines are never hidden.
    */
    'cache_ttl' => 0,

    /*
    | Not used since 1.1. Kept so older published config files still load.
    */
    'chunk_size' => 8192,
];
