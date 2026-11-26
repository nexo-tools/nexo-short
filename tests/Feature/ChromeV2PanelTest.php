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

    // Since the usability pass of F3 (2026-11-26) the line is the shared one of
    // <x-nexo-sign-in-options>, the same in the five tools.
    $this->get(panelUrl('login'))->assertOk()->assertSee('data-nexo-id-explainer', false)
        ->assertSee(__('nexo.auth.explainer'));

    // Standalone there is no Nexo ID to explain.
    config(['nexo-sso.enabled' => false]);
    $this->get(panelUrl('login'))->assertOk()->assertDontSee('data-nexo-id-explainer', false);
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

    // nexo-ui v2.2: the hero's sign-up is NexoChrome::signUpUrl() — Nexo ID's
    // sign-up through this tool, so the new account comes back to the panel —
    // and the ghost «Sign in» goes through Nexo ID too. Never the issuer's
    // /register written by hand, never the local /login or /register.
    preg_match('#<a class="nexo-btn nexo-btn--primary" href="([^"]+)" data-landing-cta>#', $html, $m);
    expect(html_entity_decode($m[1] ?? ''))->toBe(route('nexo-sso.enter', ['to' => '/panel', 'signup' => 1]));
    preg_match('#<a class="nexo-btn nexo-btn--ghost" href="([^"]+)">#', $html, $g);
    expect(html_entity_decode($g[1] ?? ''))->toBe(route('nexo-sso.enter', ['to' => '/panel']));
    expect($html)->not->toContain('href="'.route('login').'"')
        ->not->toContain('href="'.route('register').'"')
        ->not->toContain('https://id.example.test/register');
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

// Review 2026-11-26: opening a menu (account, switcher, language) left the focus
// on its button. `items()` ran from the trigger's @click, where Alpine's `$el`
// is the trigger itself, so it found no [role=menuitem] and focused nothing:
// Enter opened the menu and the next Tab closed it again. `$root` is the
// component's element wherever the method is called from. (Template fix sent
// for templates/nexo-ui/js/nexo-ui.js; verified in Chromium and WebKit.)
it('opens a menu with the focus on its first item ($root, never the caller\'s $el)', function () {
    $js = (string) file_get_contents(resource_path('js/nexo-ui.js'));
    $menu = substr($js, (int) strpos($js, "Alpine.data('nexoMenu'"));

    preg_match('/\n\s*items\(\) \{(.*?)\n\s*\},/s', $menu, $items);
    preg_match('/\n\s*trigger\(\) \{(.*?)\n\s*\},/s', $menu, $trigger);

    expect($items[1] ?? '')->toContain('this.$root')->not->toContain('this.$el');
    expect($trigger[1] ?? '')->not->toContain('this.$el');
    expect($menu)->toMatch('/toggle\(\) \{.*?this\.focusItem\(0\)/s');
});
