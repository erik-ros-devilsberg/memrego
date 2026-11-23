<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Foundation\Vite;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The security headers on every response (global middleware, so errors and
 * the API get them too): a strict Content-Security-Policy that forbids
 * framing, nosniff, a referrer policy, and HSTS over https.
 *
 * Scripts come only from our own origin: the shell's one inline block is JSON
 * data (`type="application/json"`), which CSP does not run. Styles allow
 * 'unsafe-inline' because the brand colours are a `<style>` the SPA writes at
 * runtime. Live updates connect to Reverb's websocket. In local only, while
 * Vite's dev server runs (HMR), its origin is allowed as well.
 */
class SecurityHeaders
{
    public function __construct(private readonly Vite $vite) {}

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('Content-Security-Policy', $this->policy());
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }

    private function policy(): string
    {
        $dev = $this->viteDevServer();
        $devSocket = $dev === null ? null : (string) preg_replace('#^http#', 'ws', $dev);

        $directives = [
            'default-src' => ["'self'"],
            'script-src' => ["'self'", $dev],
            'style-src' => ["'self'", "'unsafe-inline'", $dev],
            'img-src' => ["'self'", 'data:', 'blob:', $dev],
            'font-src' => ["'self'", $dev],
            'connect-src' => ["'self'", $this->reverbSocket(), $dev, $devSocket],
            'manifest-src' => ["'self'"],
            'worker-src' => ["'self'"],
            'object-src' => ["'none'"],
            'base-uri' => ["'self'"],
            'form-action' => ["'self'"],
            'frame-ancestors' => ["'none'"],
        ];

        return collect($directives)
            ->map(fn (array $sources, string $name) => $name.' '.implode(' ', array_filter($sources)))
            ->implode('; ');
    }

    /** The websocket origin live updates use, or null without Reverb. */
    private function reverbSocket(): ?string
    {
        $options = (array) config('broadcasting.connections.reverb.options');
        $host = $options['host'] ?? null;
        if (! is_string($host) || $host === '') {
            return null;
        }
        $scheme = ($options['scheme'] ?? 'https') === 'https' ? 'wss' : 'ws';

        return "{$scheme}://{$host}:".(int) ($options['port'] ?? 443);
    }

    /** Vite's dev server origin, in local while it runs; null otherwise. */
    private function viteDevServer(): ?string
    {
        if (! app()->isLocal() || ! $this->vite->isRunningHot()) {
            return null;
        }
        $url = trim((string) file_get_contents($this->vite->hotFile()));

        return $url === '' ? null : rtrim($url, '/');
    }
}
