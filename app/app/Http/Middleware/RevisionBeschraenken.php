<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Auditors see the books and nothing else, and only until their access ends.
 * Checked on every request, so ending an access takes effect at once.
 */
class RevisionBeschraenken
{
    private const ERLAUBT = ['logout', 'password.edit', 'password.update', 'appearance'];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user?->istRevision()) {
            return $next($request);
        }

        if ($user->revisionAbgelaufen()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->with('status', 'Der Revisionszugang ist abgelaufen.');
        }

        $name = (string) $request->route()?->getName();
        if ($name === 'dashboard') {
            return redirect()->route('buchhaltung.index');
        }
        $buecher = str_starts_with($name, 'buchhaltung.') && $request->isMethod('GET');
        abort_unless($buecher || in_array($name, self::ERLAUBT, true), 403);

        return $next($request);
    }
}
