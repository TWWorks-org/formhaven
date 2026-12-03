<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Make $request->ip() the visitor's address rather than the reverse proxy's.
 *
 * Reads the single-IP header set by our reverse proxy (X-Real-IP from bunny.net,
 * or CF-Connecting-IP when running behind Cloudflare) and ignores client-supplied
 * X-Forwarded-For chains so a visitor cannot spoof per-IP rate limits.
 *
 * Trusting the header only when it parses as a valid IP leaves direct local
 * requests and tests unchanged.
 */
class TrustCloudflare
{
    public const HEADER = 'CF-Connecting-IP';

    public const BUNNY_HEADER = 'X-Real-IP';

    public function handle(Request $request, Closure $next): Response
    {
        foreach ([self::BUNNY_HEADER, self::HEADER] as $header) {
            $client = $request->headers->get($header);

            if (is_string($client) && filter_var($client, FILTER_VALIDATE_IP) !== false) {
                // Set REMOTE_ADDR rather than a Laravel-only accessor so $request->ip(),
                // rate limiters, and server-bag readers all see the same address.
                $request->server->set('REMOTE_ADDR', $client);
                break;
            }
        }

        return $next($request);
    }
}
