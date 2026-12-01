<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Baseline browser security headers for every web response.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        // Only this app may frame its pages (clickjacking). Locally the
        // /simulasi monitor frames the role pages from *.restoku.localhost.
        $ancestors = app()->isLocal() ? "'self' http://*.localhost:*" : "'self'";
        $response->headers->set('Content-Security-Policy', "frame-ancestors {$ancestors}");
        if (! app()->isLocal()) {
            $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        }

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'geolocation=(), microphone=(), payment=()');

        // Do not advertise the PHP version.
        header_remove('X-Powered-By');
        $response->headers->remove('X-Powered-By');

        return $response;
    }
}
