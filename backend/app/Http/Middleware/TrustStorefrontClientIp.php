<?php

namespace App\Http\Middleware;

use App\Domain\Appearance\Services\AppearanceService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The Next.js storefront calls the API from its own server for every
 * shopper, so without this all shoppers would share one rate-limit bucket
 * (the storefront's IP). When a request carries the shared
 * STOREFRONT_SECRET, the shopper's IP from X-Client-IP is used instead.
 * Without the secret the header is ignored, so nobody else can pick an IP.
 */
class TrustStorefrontClientIp
{
    public function handle(Request $request, Closure $next): Response
    {
        $secret = AppearanceService::storefrontSecret();
        $presented = $request->header('X-Storefront-Secret');
        $ip = $request->header('X-Client-IP');

        if ($secret !== null && is_string($presented) && hash_equals($secret, $presented)
            && is_string($ip) && filter_var($ip, FILTER_VALIDATE_IP) !== false) {
            $request->server->set('REMOTE_ADDR', $ip);
        }

        return $next($request);
    }
}
