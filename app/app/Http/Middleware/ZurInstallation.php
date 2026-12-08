<?php

namespace App\Http\Middleware;

use App\Support\Installation;
use Closure;
use Illuminate\Http\Request;

/** Sends every request to the web installer while the application has no key yet. */
class ZurInstallation
{
    public function handle(Request $request, Closure $next)
    {
        if (! Installation::istInstalliert() && ! $request->is('installieren', 'up')) {
            return redirect('/installieren');
        }

        return $next($request);
    }
}
