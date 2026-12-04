<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * One address for the whole site (search engines): in production, a page asked on another host (kova-market.com
 * without "www") or over plain http is sent, permanently, to the same path on APP_URL (https://www.kova-market.com).
 * Only GET and HEAD: payment returns and webhooks posted to another host still reach the application. The query
 * string goes along (an ad's click id, utm_ tags).
 */
class CanonicalHost
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! app()->isProduction() || ! $request->isMethodSafe() || $request->is('up')) {
            return $next($request);
        }

        $canonical = parse_url((string) config('app.url'));
        $host = $canonical['host'] ?? null;
        $https = ($canonical['scheme'] ?? 'https') === 'https';

        if ($host === null || ($request->getHost() === $host && (! $https || $request->isSecure()))) {
            return $next($request);
        }

        // The query string taken as sent (QUERY_STRING), not from the request URI: at the host, the URI reaching the
        // application on these redirects had lost it, and with it the ads' click ids (fbclid, gclid) and utm_ tags.
        $path = $request->getBaseUrl().$request->getPathInfo();
        $query = (string) ($request->server('QUERY_STRING') ?: parse_url($request->getRequestUri(), PHP_URL_QUERY));

        return redirect()->to(($https ? 'https' : 'http').'://'.$host.$path.($query !== '' ? '?'.$query : ''), 301);
    }
}
