<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** The personal link carries its secret in the URL: never pass it on to other sites, never index it. */
class KeinReferer
{
    public function handle(Request $request, Closure $next): Response
    {
        $antwort = $next($request);
        $antwort->headers->set('Referrer-Policy', 'no-referrer');
        $antwort->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $antwort;
    }
}
