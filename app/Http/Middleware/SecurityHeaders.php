<?php

namespace App\Http\Middleware;

use App\Services\NexoSso\NexoSsoService;
use App\Support\ShortHost;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    /**
     * Attach security headers and a self-contained Content-Security-Policy to
     * every web response. The policy allows only same-origin resources (no CDNs,
     * no external fonts) — matching the project's zero-external-requests rule.
     *
     * Adapted from the nexo-agenda / nexo-links canonical SecurityHeaders (CATALOG).
     */
    public function handle(Request $request, Closure $next): Response
    {
        $signedIn = $this->signedIn($request);

        $response = $next($request);

        foreach ($this->headers($request) as $name => $value) {
            $response->headers->set($name, $value);
        }

        // Nothing behind a session may come back from the browser cache: after
        // signing out, the back button would show the panel again. Same for the
        // auth screens (a form with a CSRF token, an SSO hand-off). (§3, F3)
        if ($signedIn || $this->signedIn($request) || $this->isAuthSurface($request)) {
            $response->headers->set('Cache-Control', 'no-store, private');
        }

        return $response;
    }

    private function signedIn(Request $request): bool
    {
        return $request->hasSession() && Auth::guard('web')->check();
    }

    /** The auth screens and every /auth/nexo/* endpoint. */
    private function isAuthSurface(Request $request): bool
    {
        return $request->is(
            'login', 'register', 'forgot-password', 'reset-password', 'reset-password/*',
            'verify-email', 'verify-email/*', 'auth/nexo', 'auth/nexo/*',
        );
    }

    /** @return array<string, string> */
    private function headers(Request $request): array
    {
        $headers = [
            'Content-Security-Policy' => $this->contentSecurityPolicy($request),
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), interest-cohort=()',
            'Cross-Origin-Opener-Policy' => 'same-origin',
            'X-XSS-Protection' => '0',
        ];

        // Instruct browsers to stay on HTTPS once the site is served securely.
        if ($request->secure()) {
            $headers['Strict-Transport-Security'] = 'max-age=31536000; includeSubDomains';
        }

        return $headers;
    }

    private function contentSecurityPolicy(Request $request): string
    {
        // Host-scoped script policy (two-host isolation, ADR-001):
        //  - Panel host: runs Alpine (needs 'unsafe-eval') and exactly one inline
        //    <script>, the FOUC-free theme-init, allow-listed by its sha256 hash —
        //    never 'unsafe-inline' for scripts. Recompute the hash if the snippet
        //    in partials/theme-init.blade.php changes.
        //  - Short host: cookieless redirects/report/404 with no JS at all, so it
        //    keeps the tightest script-src ('self' only) — no eval, no hash.
        // Inline styles cover the odd style attribute; fonts are self-hosted, so
        // every source is same-origin. Zero external requests on the browser.
        $script = "'self'";
        $style = "'self' 'unsafe-inline'";
        $connect = "'self'";

        if (! ShortHost::matches($request)) {
            $script .= " 'unsafe-eval' 'sha256-QY4re+NFw+ChK0c8H/EaTpktoUisSWU0fL7V6J43umM='";
            // Panel host only: permit the Nexo Tools hub so the opt-in cookieless
            // pageview beacon is not blocked. It only fires when
            // NEXO_BEACON_ENABLED renders the beacon metas. The origin comes from
            // NEXO_BEACON_ENDPOINT (the URL the beacon posts to), so a self-hosted
            // or local hub is not blocked by a hard-coded production host. The
            // short host is never widened — it stays connect-src 'self'. Mirror
            // in .htaccess (the default endpoint is written there literally).
            if (($hub = $this->beaconOrigin()) !== null) {
                $connect .= " {$hub}";
            }
        }

        // Allow the Vite dev server (and its websocket) while running HMR locally.
        if ($dev = $this->viteDevServer()) {
            $script .= " {$dev}";
            $style .= " {$dev}";
            $connect .= " {$dev} ".preg_replace('#^http#', 'ws', $dev);
        }

        // Forms hand the browser to Nexo ID when SSO is on: the central logout
        // is a POST that redirects to its end_session, and Chrome applies
        // form-action to every redirect after a submit. Only the issuer's
        // origin is added, never a wildcard. Mirror in .htaccess.
        $formAction = "'self'";
        if (config('nexo-sso.enabled') && ($issuer = NexoSsoService::issuerOrigin()) !== null) {
            $formAction .= ' '.$issuer;
        }

        return implode('; ', [
            "default-src 'self'",
            "base-uri 'self'",
            "form-action {$formAction}",
            "frame-ancestors 'none'",
            "object-src 'none'",
            "img-src 'self' data:",
            "font-src 'self'",
            "script-src {$script}",
            "style-src {$style}",
            "connect-src {$connect}",
        ]);
    }

    /** scheme://host[:port] of the configured beacon endpoint, or null if it is not an http(s) URL. */
    private function beaconOrigin(): ?string
    {
        $parts = parse_url((string) config('nexo.beacon.endpoint', ''));

        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host'])
            || ! in_array(strtolower($parts['scheme']), ['http', 'https'], true)) {
            return null;
        }

        return strtolower($parts['scheme']).'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');
    }

    private function viteDevServer(): ?string
    {
        $hotFile = public_path('hot');

        if (! app()->environment('local') || ! is_file($hotFile)) {
            return null;
        }

        $url = trim((string) file_get_contents($hotFile));

        return $url === '' ? null : rtrim($url, '/');
    }
}
