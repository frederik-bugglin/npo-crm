<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** A locked person is signed out on the next request, not only at the next login. */
class GesperrteAbmelden
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->gesperrt_am) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->with('status', 'Dein Zugang ist gesperrt. Wende dich an die Administration deines Vereins.');
        }

        return $next($request);
    }
}
