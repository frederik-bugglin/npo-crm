<?php

namespace App\Http\Middleware;

use Illuminate\Http\Middleware\TrustProxies;

/**
 * Behind a reverse proxy (HTTPS offloading) links must follow X-Forwarded-Proto/Host.
 * Only the proxies in TRUSTED_PROXIES are trusted: a comma separated list, or * on a closed test server.
 * Read at request time, because the environment is not loaded yet when bootstrap/app.php runs.
 */
class VertrauenswuerdigeProxies extends TrustProxies
{
    protected function proxies()
    {
        $proxies = (string) config('app.trusted_proxies');

        if ($proxies === '') {
            return null;
        }

        return $proxies === '*' ? '*' : array_map('trim', explode(',', $proxies));
    }
}
