<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Set the SEC-HEADERS response headers on every response.
 *
 * The CSP keeps 'unsafe-inline' and 'unsafe-eval' for scripts because
 * Livewire and Alpine evaluate inline expressions and Flux injects inline
 * style/script fragments; everything else is restricted to same-origin.
 *
 * Re-verified in Epic 10: dropping 'unsafe-eval' from script-src failed 27
 * of 35 browser smoke tests with "Uncaught EvalError: Evaluating a string
 * as JavaScript violates the Content Security Policy directive" because
 * Alpine (bundled with Livewire) evaluates its expressions with new
 * Function(), so the directive must stay until a CSP-safe Alpine build is
 * adopted.
 *
 * Belivya phase 4: images may also come from the configured object storage
 * host (Supabase Storage in production), and production responses over
 * HTTPS add HSTS and upgrade-insecure-requests. Mercado Pago checkout is a
 * top-level redirect, so form-action stays same-origin.
 */
class SetSecurityHeaders
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(), usb=()');
        $response->headers->set('Content-Security-Policy', $this->contentSecurityPolicy($request));

        if ($request->isSecure() && app()->isProduction()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }

    private function contentSecurityPolicy(Request $request): string
    {
        $imageSources = array_filter(["'self'", 'data:', $this->storageOrigin()]);

        $directives = [
            "default-src 'self'",
            "script-src 'self' 'unsafe-inline' 'unsafe-eval'",
            "style-src 'self' 'unsafe-inline'",
            'img-src '.implode(' ', array_unique($imageSources)),
            "font-src 'self' data:",
            "connect-src 'self'",
            "object-src 'none'",
            "base-uri 'self'",
            "frame-ancestors 'none'",
            "form-action 'self'",
        ];

        if ($request->isSecure() && app()->isProduction()) {
            $directives[] = 'upgrade-insecure-requests';
        }

        return implode('; ', $directives);
    }

    /**
     * Origin of the public image storage when it is not served by the app
     * itself (e.g. https://xyz.supabase.co), or null.
     */
    private function storageOrigin(): ?string
    {
        $url = (string) config('filesystems.disks.'.config('filesystems.public_images_disk', 'public').'.url');

        $parts = parse_url($url);

        if (! isset($parts['scheme'], $parts['host'])) {
            return null;
        }

        return $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');
    }
}
