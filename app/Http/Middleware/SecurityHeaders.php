<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $nonce = Vite::useCspNonce();
        $response = $next($request);

        $headers = [
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'SAMEORIGIN',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), payment=(), geolocation=(self)',
            'Cross-Origin-Opener-Policy' => 'same-origin',
        ];

        // The Vite dev server needs inline scripts and web sockets.
        if (! Vite::isRunningHot()) {
            $headers['Content-Security-Policy'] = $this->policy($nonce);
        }

        if ($request->isSecure()) {
            $headers['Strict-Transport-Security'] = 'max-age=31536000; includeSubDomains';
        }

        // Pages behind a login must not come back with the browser's Back button after signing out.
        if ($request->user() !== null && ! $response->headers->has('Cache-Control')) {
            $headers['Cache-Control'] = 'no-store, private';
        }

        foreach ($headers as $name => $value) {
            $response->headers->set($name, $value);
        }

        return $response;
    }

    private function policy(string $nonce): string
    {
        $turnstile = 'https://challenges.cloudflare.com';

        return implode('; ', [
            "default-src 'self'",
            "script-src 'self' 'nonce-{$nonce}' {$turnstile}",
            // Components set positions with inline styles, which cannot carry a nonce.
            "style-src 'self' 'unsafe-inline'",
            "img-src 'self' data: blob: https://*.tile.openstreetmap.org",
            "media-src 'self'",
            "font-src 'self' data:",
            "connect-src 'self'",
            // 'self' for article previews, the last two for the video sites articles may use.
            "frame-src 'self' {$turnstile} https://www.openstreetmap.org https://www.youtube-nocookie.com https://player.vimeo.com",
            "form-action 'self' https://www.payfast.co.za https://sandbox.payfast.co.za https://accounts.google.com",
            "frame-ancestors 'self'",
            "base-uri 'self'",
            "object-src 'none'",
        ]);
    }
}
