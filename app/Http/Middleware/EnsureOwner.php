<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Guards owner-only routes: returns 404 when the user is not a verified owner
 * so the route does not announce itself, and adds X-Robots-Tag: noindex, nofollow.
 */
class EnsureOwner
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->user()?->isOwner() === true, 404, headers: [
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);

        $response = $next($request);
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }
}
