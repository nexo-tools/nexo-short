<?php

// The multi-instance, env-gated attribution (add-branding-footer standard) lives
// on the short host's minimal pages via <x-attribution>. The panel host carries
// the canonical ecosystem powered-by inside the nexo-footer instead (covered by
// tests/Feature/Nexo/EcosystemChromeTest).

it('AC-20: renders the attribution footer on the short host when enabled', function () {
    config([
        'nexo.attribution.enabled' => true,
        'nexo.attribution.text' => 'Powered by alvarocdev.com',
        'nexo.attribution.url' => 'https://alvarocdev.com',
    ]);

    $this->get(shortUrl('/report'))
        ->assertOk()
        ->assertSee('powered by alvarocdev.com')
        ->assertSee('https://alvarocdev.com', false);
});

it('AC-20: says «powered by» / «made with» in the visitor\'s language, the name intact', function () {
    config([
        'nexo.attribution.enabled' => true,
        'nexo.attribution.text' => 'made with Nexo Short',
    ]);

    $this->get(shortUrl('/report'), ['Accept-Language' => 'es'])->assertSee('hecho con Nexo Short');
    $this->get(shortUrl('/report'), ['Accept-Language' => 'pt-BR'])->assertSee(__('nexo.footer.made_with', ['name' => 'Nexo Short'], 'pt'));

    // Any other phrase is shown as it is, never prefixed.
    config(['nexo.attribution.text' => 'Un acortador de Ana']);
    $this->get(shortUrl('/report'), ['Accept-Language' => 'en'])->assertSee('Un acortador de Ana');
});

it('AC-20: hides the attribution footer when disabled', function () {
    config(['nexo.attribution.enabled' => false]);

    $this->get(shortUrl('/report'))->assertDontSee('alvarocdev.com');
});

it('AC-20: falls back to the product, never the upstream author, when unconfigured', function () {
    // A third-party instance that configures nothing must not end up running an
    // ad for alvarocdev.com (add-branding-footer: open-source multi-instance
    // products carry a neutral product default).
    config([
        'nexo.attribution.enabled' => true,
        'nexo.attribution.text' => null,
        'nexo.attribution.url' => null,
    ]);

    $html = $this->get(shortUrl('/report'))->assertOk()->getContent();

    expect(str_contains($html, 'made with Nexo Short'))->toBeTrue('The short host does not credit the product.');
    expect(str_contains($html, 'alvarocdev.com'))->toBeFalse('The short host is advertising the upstream author.');
});
