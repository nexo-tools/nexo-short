<?php

use App\Models\Link;
use App\Models\User;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;

// Guardian (critical, ADR-001): the Nexo chrome (header/app-switcher/footer),
// the theme-init and the built frontend live ONLY on the panel host. The short
// host serves cookieless redirects/report/404 with none of it, and keeps the
// tightest CSP. This locks in the two-host isolation while carrying the brand.

$chromeMarkers = ['nexo-header', 'nexo-footer', 'nexo-menu', '/ecosystem/', 'data-theme', 'nexoTheme'];

it('keeps the short-host report free of panel chrome and theme-init', function () use ($chromeMarkers) {
    $html = $this->get(shortUrl('/report'))->assertOk()->getContent();

    foreach ($chromeMarkers as $marker) {
        expect($html)->not->toContain($marker);
    }
});

it('keeps the short-host 404 free of panel chrome and theme-init', function () use ($chromeMarkers) {
    $html = $this->get(shortUrl('/no-such-slug'))->assertNotFound()->getContent();

    foreach ($chromeMarkers as $marker) {
        expect($html)->not->toContain($marker);
    }
});

it('keeps every OTHER short-host error page chrome-free too, not just the 404', function () use ($chromeMarkers) {
    // The report form is the one short-host surface a user can rate-limit, so a
    // 429 renders errors/429 ON the cookieless domain. Every error view shares
    // components/error-layout, which is where the host branch lives — without it
    // the panel shell (chrome + theme-init + Vite bundle) leaks onto nxo.li.
    config()->set('nexo.report_rate.per_ip', 1);

    $payload = ['slug' => 'abc123', 'reason' => 'spam'];
    $this->post(shortUrl('/report'), $payload)->assertOk();

    $html = $this->post(shortUrl('/report'), $payload)->assertStatus(429)->getContent();

    foreach ($chromeMarkers as $marker) {
        expect($html)->not->toContain($marker);
    }
});

it('keeps chrome off the redirect itself (no body leak)', function () {
    Link::factory()->for(User::factory())->create(['slug' => 'iso1', 'is_active' => true, 'target_url' => 'https://example.com']);

    $html = $this->get(shortUrl('/iso1'))->assertStatus(302)->getContent();

    expect($html)->not->toContain('nexo-header');
});

it('renders the full chrome on the panel host', function () {
    $html = $this->get(panelUrl('/'))->assertOk()->getContent();

    expect($html)->toContain('nexo-header')
        ->and($html)->toContain('nexo-footer')
        ->and($html)->toContain('nexo-menu')
        ->and($html)->toContain('/ecosystem/nexoshort.svg')
        ->and($html)->toContain('data-theme');
});

it('keeps the short-host CSP tighter than the panel (no eval, no inline-script hash)', function () {
    $shortCsp = (string) $this->get(shortUrl('/report'))->headers->get('Content-Security-Policy');
    $panelCsp = (string) $this->get(panelUrl('/'))->headers->get('Content-Security-Policy');

    // Short host: script-src stays 'self' only.
    expect($shortCsp)->toContain("script-src 'self'")
        ->and($shortCsp)->not->toContain('unsafe-eval')
        ->and($shortCsp)->not->toContain('sha256-');

    // Panel host: Alpine (unsafe-eval) + the hash-allow-listed theme-init.
    expect($panelCsp)->toContain('unsafe-eval')
        ->and($panelCsp)->toContain('sha256-');
});

it('keeps the short-host root free of panel chrome and cookieless', function () use ($chromeMarkers) {
    $response = $this->get(shortUrl('/'))->assertOk();

    foreach ($chromeMarkers as $marker) {
        expect($response->getContent())->not->toContain($marker);
    }
    expect($response->headers->getCookies())->toBeEmpty();
});

// Chrome v2 adds `Route::fallback` as the last route so the panel's 404 runs
// inside `web` and knows who is signed in. It must stay a PANEL-host route: on
// the short host every GET is answered by the domain-scoped catch-all that is
// registered first, so nxo.li never gets the panel chrome, a session cookie or
// the panel 404 (and nothing there can trigger the SSO silent attempt).
it('never lets a short-host request reach the panel fallback', function (string $method, string $path) {
    $request = Request::create(shortUrl($path), $method);
    try {
        $route = app('router')->getRoutes()->match($request);
        expect($route->isFallback)->toBeFalse("{$method} {$path} on the short host matched the panel fallback.");
        expect($route->getDomain())->toBe(config('nexo.short_host'));
    } catch (MethodNotAllowedHttpException) {
        expect($method)->not->toBe('GET'); // non-GET verbs stay a bare 405 (AC-49)
    }

    // Production renders errors without the debug page (which would echo this
    // test's own source, markers included).
    config(['app.debug' => false]);
    $response = $this->call($method, shortUrl($path));
    expect($response->headers->getCookies())->toBeEmpty("{$method} {$path} set a cookie on the short host.");
    expect($response->getContent())->not->toContain('data-nexo-header');
})->with([
    ['GET', '/a/b/c'],
    ['GET', '/apple-touch-icon.png'],
    ['GET', '/nexo-header-everywhere/x1'],
    ['HEAD', '/x/y'],
    ['POST', '/a/b'],
]);

it('serves the panel 404 through the fallback, with the chrome', function () {
    $request = Request::create(panelUrl('/a/b/c'), 'GET');
    expect(app('router')->getRoutes()->match($request)->getName())->toBe('fallback');

    $this->get(panelUrl('/a/b/c'))->assertNotFound()->assertSee('data-nexo-header', false);
});
