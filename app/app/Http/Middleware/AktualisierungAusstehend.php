<?php

namespace App\Http\Middleware;

use App\Support\Aktualisierung;
use Closure;
use Illuminate\Http\Request;

/**
 * After new files were uploaded, the old database must not be used until it is migrated:
 * the operator (administration of a single organisation) is led to the update page, everyone else sees a short notice.
 */
class AktualisierungAusstehend
{
    public function __construct(private Aktualisierung $aktualisierung) {}

    public function handle(Request $request, Closure $next)
    {
        if ($request->is('login', 'logout', 'aktualisieren', 'aktualisieren/*') || ! $this->aktualisierung->noetig()) {
            return $next($request);
        }

        if ($request->user()?->can('sichern')) {
            return redirect('/aktualisieren');
        }

        return response()->view('aktualisierung.wartung', [], 503);
    }
}
