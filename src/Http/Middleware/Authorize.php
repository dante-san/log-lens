<?php

namespace Laxmidhar\LogLens\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Laxmidhar\LogLens\LogLens;

class Authorize
{
    public function handle(Request $request, Closure $next)
    {
        abort_unless(LogLens::check($request), 403);

        return $next($request);
    }
}
