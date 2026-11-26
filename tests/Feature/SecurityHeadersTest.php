<?php

it('AC-18: sends the security headers on every response', function () {
    $response = $this->get('/');

    $response->assertOk();
    $response->assertHeader('X-Content-Type-Options', 'nosniff');
    $response->assertHeader('X-Frame-Options', 'DENY');
    $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
    $response->assertHeader('Cross-Origin-Opener-Policy', 'same-origin');
    expect($response->headers->get('Permissions-Policy'))->toContain('camera=()');
});

it('AC-18: sends a self-contained content-security-policy with no external hosts', function () {
    $csp = $this->get('/')->headers->get('Content-Security-Policy');

    expect($csp)
        ->toContain("default-src 'self'")
        ->toContain("object-src 'none'")
        ->toContain("frame-ancestors 'none'")
        ->toContain("base-uri 'self'")
        ->toContain("form-action 'self'")
        ->toContain("script-src 'self'");

    // The only permitted external host is the Nexo Tools hub (opt-in cookieless
    // beacon in connect-src on the panel host); nothing else leaks into the policy.
    expect($csp)->toContain("connect-src 'self' https://nexotools.alvarocdev.com");
    expect(str_replace('https://nexotools.alvarocdev.com', '', $csp))
        ->not->toContain('http://')
        ->not->toContain('https://');
});

it('AC-18: connect-src follows the configured beacon endpoint, not a hard-coded hub', function () {
    // A self-hosted (or local e2e) hub: the beacon posts to NEXO_BEACON_ENDPOINT, so
    // that is the origin the browser must be allowed to reach — and only that one.
    config(['nexo.beacon.endpoint' => 'http://nexotools.localhost:9080/beacon']);

    $csp = (string) $this->get(panelUrl('/'))->headers->get('Content-Security-Policy');
    preg_match('/connect-src ([^;]+)/', $csp, $m);

    expect(trim($m[1] ?? ''))->toBe("'self' http://nexotools.localhost:9080");

    // The isolated short host is never widened, whatever the endpoint.
    $short = (string) $this->get(shortUrl('/'))->headers->get('Content-Security-Policy');
    preg_match('/connect-src ([^;]+)/', $short, $s);

    expect(trim($s[1] ?? ''))->toBe("'self'");
});

it('AC-18: connect-src stays self-only when the beacon endpoint is not an http(s) URL', function () {
    config(['nexo.beacon.endpoint' => 'javascript:alert(1)']);

    $csp = (string) $this->get(panelUrl('/'))->headers->get('Content-Security-Policy');
    preg_match('/connect-src ([^;]+)/', $csp, $m);

    expect(trim($m[1] ?? ''))->toBe("'self'");
});

it('AC-18: does not advertise HSTS over plain http', function () {
    $response = $this->get('http://localhost/');

    expect($response->headers->has('Strict-Transport-Security'))->toBeFalse();
});

it('AC-18: advertises HSTS over https', function () {
    $response = $this->get('https://localhost/');

    expect($response->headers->get('Strict-Transport-Security'))
        ->toContain('max-age=31536000');
});
