<?php

namespace App\Http\Middleware;

use App\Services\Security\SecurityMonitor;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Makes $request->ip() the visitor's own address everywhere, not Cloudflare's.
 *
 * Behind Cloudflare the nearest address can be one of Cloudflare's, shared by
 * thousands of people. Every sign-in limit, PIN-guessing limit and "throttle"
 * counts by $request->ip(), so with Cloudflare's address in it one person
 * guessing passwords could lock out everyone using the same Cloudflare server,
 * and a guesser would be counted together with strangers. Cloudflare puts the
 * visitor's real address in CF-Connecting-IP and overwrites any copy a visitor
 * sends, so it is used, but only when the request really came from
 * Cloudflare (SecurityMonitor::clientIp checks the address is Cloudflare's).
 * Someone reaching the server directly cannot use the header to pretend.
 *
 * Runs straight after TrustProxies: the trusted proxy's forwarded address is
 * replaced with the visitor's, so the scheme and host it forwarded still count.
 */
class UseVisitorAddress
{
    public function handle(Request $request, Closure $next): Response
    {
        $ip = $request->ip();
        $visitor = SecurityMonitor::clientIp($request);

        if ($visitor !== null && $visitor !== $ip) {
            // Only the forwarded address is changed, never REMOTE_ADDR: the
            // proxy must stay trusted, or its https would stop counting and
            // RedirectToHttps would send every page back to itself.
            $request->headers->set('X-Forwarded-For', $visitor);
            $request->server->set('HTTP_X_FORWARDED_FOR', $visitor);
        }

        return $next($request);
    }
}
