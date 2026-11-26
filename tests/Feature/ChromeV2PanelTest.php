<?php

use App\Models\User;
use App\Support\NexoChrome;

// Nexo Short's side of chrome v2 (the guardians in tests/Feature/Nexo/ cover
// the shared contract): what this tool adapts.

it('calls its panel «Tus links cortos» in the menu, the sheet, the tab and the h1', function () {
    app()->setLocale('es');
    expect(NexoChrome::panelLabel())->toBe('Tus links cortos');

    $html = $this->actingAs(User::factory()->create())->get(panelUrl('panel?lang=es'))->assertOk()->getContent();

    expect($html)->toContain('<title>Tus links cortos — Nexo Short</title>')
        ->toMatch('#<h1[^>]*>\s*Tus links cortos\s*</h1>#')
        ->toMatch('#data-nexo-account-panel[^>]*>\s*Tus links cortos#')
        ->toMatch('#data-nexo-sheet-panel>Tus links cortos#');
});

it('H-06: says in one line what Nexo ID is on the sign-in screen', function () {
    config(['nexo-sso.enabled' => true, 'nexo-sso.issuer' => 'https://id.example.test']);

    $this->get(panelUrl('login'))->assertOk()->assertSee('data-short-nexo-id-intro', false)
        ->assertSee(__('Nexo ID is your one account for every Nexo tool: with the same email and password you sign in to Nexo Short, Nexo Links and the rest.'));

    // Standalone there is no Nexo ID to explain.
    config(['nexo-sso.enabled' => false]);
    $this->get(panelUrl('login'))->assertOk()->assertDontSee('data-short-nexo-id-intro', false);
});

it('sends a signed-in visitor of the landing to the panel, never to sign in again', function () {
    $this->actingAs(User::factory()->create());

    $html = $this->get(panelUrl('/'))->assertOk()->getContent();

    expect(preg_match('#<a class="nexo-btn nexo-btn--primary" href="([^"]+)" data-landing-cta>#', $html, $m))->toBe(1);
    expect(html_entity_decode($m[1]))->toBe(route('panel'));
    expect($html)->toContain(e(__('Go to your short links')))
        ->not->toContain('href="'.route('login').'"');
});

it('sends a guest of the landing through Nexo ID to the panel in sso mode', function () {
    config(['nexo-sso.enabled' => true, 'nexo-sso.issuer' => 'https://id.example.test', 'nexo-sso.auth_mode' => 'sso']);

    $html = $this->get(panelUrl('/'))->assertOk()->getContent();

    preg_match('#<a class="nexo-btn nexo-btn--primary" href="([^"]+)" data-landing-cta>#', $html, $m);
    expect(html_entity_decode($m[1] ?? ''))->toBe(route('nexo-sso.enter', ['to' => '/panel']));
    expect($html)->not->toContain('href="'.route('login').'"')
        ->not->toContain('href="'.route('register').'"');
});

it('offers no «Crear cuenta» when this instance closed its local sign-up', function () {
    config(['nexo-sso.enabled' => false, 'nexo.allow_registration' => false]);

    expect(NexoChrome::signUpUrl())->toBeNull();

    foreach (['/', 'login', 'help'] as $path) {
        $html = $this->get(panelUrl($path))->getContent();
        expect($html)->not->toContain('href="'.route('register').'"', "[{$path}] links a sign-up that answers 404.");
    }

    config(['nexo.allow_registration' => true]);
    expect(NexoChrome::signUpUrl())->toBe(route('register'));
});

it('has no loose «Cerrar sesión» on the panel: only the account menu and the sheet', function () {
    $html = $this->actingAs(User::factory()->create())->get(panelUrl('panel'))->assertOk()->getContent();

    $logout = NexoChrome::logoutUrl();
    expect(substr_count($html, 'action="'.$logout.'"'))->toBe(2);
});
