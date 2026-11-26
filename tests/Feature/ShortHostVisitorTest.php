<?php

use App\Models\Link;
use App\Models\Report;
use App\Models\User;

// The short host is where people who never heard of Nexo land: they tapped a
// link somebody sent them. Three findings of the 2026-11-24 audit lived here:
//   H-nexoshort-07  a broken link said «Enlace no encontrado» and nothing else:
//                   no next step, the report form opened empty with its reasons
//                   in English, always Spanish and always dark;
//   H-nexoshort-12  the bare domain answered «Link not found»;
//   and the page must stay what ADR-001 makes it: cookieless, noindex, no-store,
//   no panel chrome (HostChromeIsolationTest).

it('H-07: tells whoever got a broken link what happened and what to do', function () {
    $html = $this->get(shortUrl('/typo-link'), ['Accept-Language' => 'en'])->assertNotFound()->getContent();

    expect($html)
        ->toContain(__('This short link does not work'))
        ->toContain(e(__('It does not exist or it is no longer active: it may have been typed wrong, or whoever created it turned it off.')))
        ->toContain(__('What you can do'))
        ->toContain(e(__('Check that it is complete and written exactly as you received it.')))
        ->toContain(e(__('Ask whoever sent it to you for the link again.')))
        // The link itself, so the person can compare it with what they received.
        ->toContain(config('nexo.short_host').'/typo-link');
});

it('H-07: says the same for a link that was turned off (no leak of which links existed)', function () {
    Link::factory()->for(User::factory())->create(['slug' => 'was-live', 'is_active' => false]);

    $off = $this->get(shortUrl('/was-live'))->assertNotFound()->getContent();
    $never = $this->get(shortUrl('/never-was'))->assertNotFound()->getContent();

    expect(str_replace('was-live', 'X', $off))->toBe(str_replace('never-was', 'X', $never));
});

it('H-07: opens the report form with the broken link already filled in', function () {
    $html = $this->get(shortUrl('/typo-link'))->getContent();

    expect(preg_match('#href="//'.preg_quote((string) config('nexo.short_host'), '#').'/report\?slug=typo-link"[^>]*data-short-report#', $html))
        ->toBe(1, 'The «Report this link» link does not carry the link (?slug=).');

    $this->get(shortUrl('/report?slug=typo-link'))
        ->assertOk()
        ->assertSee('name="slug" value="typo-link"', false);
});

it('H-07: never pre-fills the report with something that cannot be a short link', function () {
    $html = $this->get(shortUrl('/a/b/c.php'))->assertNotFound()->getContent();

    expect($html)->not->toContain('report?slug=');

    // And a hostile ?slug= is capped and escaped, never echoed raw.
    $report = $this->get(shortUrl('/report?slug='.urlencode('"><script>alert(1)</script>'.str_repeat('x', 60))))->getContent();
    expect($report)->not->toContain('<script>alert(1)</script>');
    // Capped at the 32 characters a short link can have (the field's maxlength).
    preg_match('/name="slug" value="([^"]*)"/', $report, $value);
    expect(mb_strlen(html_entity_decode($value[1] ?? '', ENT_QUOTES)))->toBe(32);
    // And an array (?slug[]=) is not a link: the field opens empty, no 500.
    $this->get(shortUrl('/report?slug[]=a'))->assertOk()->assertSee('name="slug" value=""', false);
});

it('H-07: speaks the visitor\'s language from Accept-Language, without a cookie', function (string $header, string $locale) {
    $response = $this->get(shortUrl('/typo-link'), ['Accept-Language' => $header])->assertNotFound();

    expect($response->getContent())
        ->toContain('<html lang="'.$locale.'"')
        ->toContain(e(__('This short link does not work', [], $locale)));
    expect($response->headers->getCookies())->toBeEmpty('The short host must stay cookieless.');
    expect((string) $response->headers->get('Vary'))->toContain('Accept-Language');
})->with([
    ['es-AR,es;q=0.9', 'es'],
    ['pt-BR,pt;q=0.9,en;q=0.5', 'pt'],
    ['en-US,en;q=0.9', 'en'],
]);

it('H-07: switches language with ?lang= for that page only, and offers the three', function () {
    $response = $this->get(shortUrl('/report?slug=abc123&lang=pt'), ['Accept-Language' => 'es']);

    $html = $response->assertOk()->getContent();
    expect($html)->toContain('<html lang="pt"')
        ->toContain(e(__('Report a link', [], 'pt')));
    expect($response->headers->getCookies())->toBeEmpty();

    // The language links keep the rest of the page's query (the report's slug).
    foreach (['es', 'en', 'pt'] as $code) {
        expect(str_contains($html, 'slug=abc123&amp;lang='.$code))->toBeTrue("No language link to [{$code}] that keeps ?slug=.");
    }
});

it('H-07: translates the report reasons and still stores the reason key', function () {
    $html = $this->get(shortUrl('/report'), ['Accept-Language' => 'es'])->getContent();

    foreach (['Malicious or scam', 'Abusive content', 'Broken link'] as $label) {
        expect(str_contains($html, e(__($label, [], 'es'))))->toBeTrue("The reason «{$label}» is not translated.");
        expect(__($label, [], 'es'))->not->toBe($label);
    }
    expect($html)->not->toContain('Malicious or scam');

    $this->post(shortUrl('/report'), ['slug' => 'abc123', 'reason' => 'malicious'], ['Accept-Language' => 'es'])->assertOk();
    expect(Report::sole()->reason)->toBe('malicious');
});

it('H-07: follows the system theme with no script and no cookie', function () {
    $html = $this->get(shortUrl('/typo-link'))->getContent();

    expect($html)
        ->toContain('color-scheme: light dark')
        ->toContain('@media (prefers-color-scheme: dark)')
        ->not->toContain('<script');
});

it('H-12: the bare short domain explains itself and points to Nexo Short', function () {
    $response = $this->get(shortUrl('/'), ['Accept-Language' => 'en']);

    $response->assertOk()
        ->assertHeader('X-Robots-Tag', 'noindex')
        ->assertSee(__('Short links made with Nexo Short'))
        ->assertSee('href="//'.config('nexo.panel_host').'"', false)
        ->assertDontSee(__('This short link does not work'));

    expect((string) $response->headers->get('Cache-Control'))->toContain('no-store');
    expect($response->headers->getCookies())->toBeEmpty();
});

it('titles the short host pages «Página — Nexo Short»', function () {
    foreach (['/', '/report', '/no-such-link'] as $path) {
        preg_match('/<title>(.*?)<\/title>/s', $this->get(shortUrl($path))->getContent(), $m);

        expect(str_ends_with(html_entity_decode($m[1] ?? ''), ' — Nexo Short'))->toBeTrue("[{$path}] title is «".($m[1] ?? '').'».');
    }
});

// Review 2026-11-26: measured in WebKit at 390 px, the report's reason picker
// was 23 px tall (Safari ignores min-height on a native select) and the
// attribution link 15 px. Every control of the short host keeps a 44 px target.
it('keeps the short host controls at 44 px, the reason picker included', function () {
    $html = $this->get(shortUrl('/report'))->assertOk()->getContent();

    preg_match('/<style>(.*?)<\/style>/s', $html, $css);
    expect($css[1] ?? '')
        ->toMatch('/\bselect \{[^}]*appearance: none/')
        ->toMatch('/\.attribution a \{[^}]*min-height: 44px/')
        ->toMatch('/input, textarea, select \{[^}]*min-height: 44px/');
});
