<?php

// The central logout is a form POST that redirects to Nexo ID's end_session,
// and Chrome applies form-action to the redirects after a submit: with
// `form-action 'self'` alone, "Sign out" closed this tool and left Nexo ID open
// (F1, sev. 4). The issuer's origin — and only it — joins form-action while SSO
// is on. The .htaccess mirror is pinned by SecurityHeadersHtaccessSyncTest.

function formActionOf(string $csp): string
{
    preg_match('/form-action ([^;]*)/', $csp, $m);

    return trim($m[1] ?? '');
}

it('allows the Nexo ID issuer origin in form-action when SSO is on', function () {
    config(['nexo-sso.enabled' => true, 'nexo-sso.issuer' => 'https://nexoid.alvarocdev.com']);

    expect(formActionOf((string) $this->get('/')->headers->get('Content-Security-Policy')))
        ->toBe("'self' https://nexoid.alvarocdev.com");
});

it('uses the origin only, never the issuer path', function () {
    config(['nexo-sso.enabled' => true, 'nexo-sso.issuer' => 'https://id.example.org:8443/tenant']);

    expect(formActionOf((string) $this->get('/')->headers->get('Content-Security-Policy')))
        ->toBe("'self' https://id.example.org:8443");
});

it('keeps form-action to self when SSO is off (standalone)', function () {
    config(['nexo-sso.enabled' => false, 'nexo-sso.issuer' => 'https://nexoid.alvarocdev.com']);

    expect(formActionOf((string) $this->get('/')->headers->get('Content-Security-Policy')))
        ->toBe("'self'");
});
