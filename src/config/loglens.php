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
    | Folders to look for log files in. null means storage/logs. Give a list, with labels if you like:
    |     'paths' => [
    |         'App' => storage_path('logs'),
    |         'Nginx' => '/var/log/nginx',
    |     ],
    | The first folder is where uploads go. Only .log and .txt files (and rotated copies like access.log.1) are shown.
    */
    'paths' => null,

    /*
    | Also show log files in folders inside those folders, up to this many levels deep.
    */
    'subfolders' => true,
    'subfolder_depth' => 3,

    /*
    | Most files listed, so a folder with thousands of old logs doesn't slow the page down.
    */
    'max_files' => 1000,

    /*
    | Log formats Log Lens can read. Each file's format is picked from its first lines.
    | Add your own class that implements Laxmidhar\LogLens\Formats\LogFormat.
    */
    'formats' => [
        \Laxmidhar\LogLens\Formats\LaravelFormat::class,
        \Laxmidhar\LogLens\Formats\JsonFormat::class,
        \Laxmidhar\LogLens\Formats\AccessLogFormat::class,
        \Laxmidhar\LogLens\Formats\NginxErrorFormat::class,
        \Laxmidhar\LogLens\Formats\ApacheErrorFormat::class,
        \Laxmidhar\LogLens\Formats\PhpFormat::class,
    ],

    /*
    | JSON API at {route_prefix}/api, behind the same middleware and access checks as the page.
    */
    'api' => true,

    /*
    | Middleware for the API only, for example ['api', 'auth:sanctum']. null uses 'middleware' above.
    */
    'api_middleware' => null,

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
    | Let people delete a log file from the page. Uses allow_clear when not set.
    */
    'allow_delete' => null,

    /*
    | Open stack trace files in your editor. One of: phpstorm, idea, vscode, vscodium, cursor, windsurf,
    | zed, sublime, atom, nova — or your own link with %path and %line, like "myeditor://open?f=%path&l=%line".
    */
    'editor' => env('LOGLENS_EDITOR'),

    /*
    | When the app runs in Docker, Sail or a VM, the folder inside it and the same folder on your machine,
    | so editor links open the right file. For example '/var/www/html' and '/Users/you/code/my-app'.
    */
    'editor_remote_path' => env('LOGLENS_REMOTE_PATH'),
    'editor_local_path' => env('LOGLENS_LOCAL_PATH'),

    /*
    | Seconds between checks for new entries when Live is on. 0 hides the Live button.
    */
    'live_interval' => 5,

    /*
    | Seconds to keep parsed results in your cache store. 0 turns caching off.
    | The cache key includes the file size and change time, so new log lines are never hidden.
    */
    'cache_ttl' => 0,

    /*
    | Log files bigger than this many MB show their newest entries right away, before they are counted.
    | Counts, page numbers and the timeline come from a small index saved in index_path, which only
    | reads the lines added since the last visit. The index is safe to delete. 0 uses it for every file.
    */
    'index_after_mb' => 20,
    'index_path' => null,

    /*
    | Not used since 1.3. Kept so older published config files still load.
    */
    'chunk_size' => 8192,
];
