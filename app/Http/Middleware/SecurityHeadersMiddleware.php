<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeadersMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $nonce = Vite::useCspNonce();

        /** @var Response $response */
        $response = $next($request);

        $isLocal = app()->environment('local');
        // Izinkan domain resmi Google reCAPTCHA pada semua respons agar navigasi SPA
        // dari halaman Admin ke /login setelah mengaktifkan reCAPTCHA tidak diblokir CSP.
        $connectSrc = $isLocal
            ? "connect-src 'self' https://www.google.com http://127.0.0.1:* http://localhost:* ws://127.0.0.1:* ws://localhost:*"
            : "connect-src 'self' https://www.google.com";
        $scriptDev = $isLocal
            ? ' http://127.0.0.1:* http://localhost:*'
            : '';

        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(self), geolocation=(self), microphone=()');

        $csp = implode('; ', [
            "default-src 'self'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'none'",
            "frame-src 'self' https://www.google.com https://recaptcha.google.com",
            "script-src 'self' 'nonce-{$nonce}'{$scriptDev} https://www.google.com https://www.gstatic.com",
            "style-src 'self' 'unsafe-inline'{$scriptDev}",
            "font-src 'self' data:{$scriptDev}",
            "img-src 'self' data: blob: https://www.gstatic.com https://www.google.com",
            "object-src 'none'",
            $connectSrc,
        ]);

        $response->headers->set('Content-Security-Policy', $csp);

        if (app()->isProduction() && $request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        if (
            $request->user() !== null
            && ! $response->headers->has('ETag')
            && ! $response->headers->has('Content-Disposition')
        ) {
            $response->headers->set('Cache-Control', 'no-store, private');
        }

        return $response;
    }
}
