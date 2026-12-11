<?php

namespace Modules\Themes\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** Writes need the panel on (`themes.enabled`) and opt-in writes (`themes.writable`); otherwise the routes don't exist. */
class EnsureThemesWritable
{
    public function handle(Request $request, Closure $next): mixed
    {
        abort_unless(config('themes.enabled') && config('themes.writable'), 404);

        return $next($request);
    }
}
