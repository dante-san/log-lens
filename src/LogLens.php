<?php

namespace Laxmidhar\LogLens;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class LogLens
{
    public const VERSION = '1.5.2';

    /**
     * @var (Closure(Request): bool)|null
     */
    protected static ?Closure $authUsing = null;

    /**
     * Decide who may open Log Lens, for example:
     *     LogLens::auth(fn ($request) => $request->user()?->is_admin);
     *
     * @param (Closure(Request): bool)|null $callback
     */
    public static function auth(?Closure $callback): void
    {
        static::$authUsing = $callback;
    }

    public static function check(Request $request): bool
    {
        if (static::$authUsing !== null) {
            return (bool) (static::$authUsing)($request);
        }

        $gate = config('loglens.gate');
        if (is_string($gate) && $gate !== '') {
            return Gate::forUser($request->user())->allows($gate);
        }

        return true;
    }

    /**
     * True when some kind of access check is set up: a closure, a gate, or auth / can middleware.
     */
    public static function isProtected(): bool
    {
        if (static::$authUsing !== null) {
            return true;
        }

        $gate = config('loglens.gate');
        if (is_string($gate) && $gate !== '') {
            return true;
        }

        foreach ((array) config('loglens.middleware', []) as $middleware) {
            if (!is_string($middleware)) {
                return true;
            }
            $name = strtolower($middleware);
            if ($name !== 'web' && $name !== 'api' && !str_starts_with($name, 'throttle')) {
                // Anything beyond the plain groups (auth, can:, a custom class) counts as a check. A limit on
                // how often the page may be opened does not.
                return true;
            }
        }

        return false;
    }

    /**
     * Deleting files follows allow_clear unless allow_delete is set.
     */
    public static function canDelete(): bool
    {
        $setting = config('loglens.allow_delete');

        return (bool) ($setting ?? config('loglens.allow_clear', true));
    }
}
