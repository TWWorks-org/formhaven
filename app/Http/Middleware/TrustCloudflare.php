<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Make $request->ip() the visitor's address rather than Cloudflare's.
 *
 * Why CF-Connecting-IP and not TrustProxies: Cloudflare appends the connecting
 * address to any X-Forwarded-For the client sent rather than replacing it, and
 * Symfony returns the leftmost untrusted entry when every proxy is trusted.
 * A visitor who sent `X-Forwarded-For: 1.2.3.4` would therefore be believed,
 * bypassing per-IP rate limits. CF-Connecting-IP has no chain: Cloudflare
 * overwrites it on every proxied request, so a client cannot forge it when the
 * origin firewall accepts traffic from Cloudflare's ranges only.
 *
 * Trusting the header only when it parses as a valid IP leaves direct local
 * requests and tests unchanged.
 */
class TrustCloudflare
{
    public const HEADER = 'CF-Connecting-IP';

    public function handle(Request $request, Closure $next): Response
    {
        $client = $request->headers->get(self::HEADER);

        if (is_string($client) && filter_var($client, FILTER_VALIDATE_IP) !== false) {
            // Set REMOTE_ADDR rather than a Laravel-only accessor so $request->ip(),
            // rate limiters, and server-bag readers all see the same address.
            $request->server->set('REMOTE_ADDR', $client);
        }

        return $next($request);
    }
}
