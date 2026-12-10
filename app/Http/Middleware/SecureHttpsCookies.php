<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecureHttpsCookies
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        // TrustProxies has already established the external request scheme.
        // Do not force HTTPS cookies on direct HTTP development requests.
        if ($request->isSecure()) {
            foreach ($response->headers->getCookies() as $cookie) {
                $response->headers->setCookie($cookie->withSecure(true));
            }
        }

        return $response;
    }
}
