<?php

use App\Models\User;

// After signing out, the back button must not bring a signed-in page back from
// the browser cache (F1: the panel reappeared with private data). Every response
// to a signed-in request, and every auth screen, is `no-store, private`.

it('sends no-store on every response to a signed-in request', function () {
    $user = User::factory()->create();

    $panel = $this->actingAs($user)->get(panelUrl('panel'));
    $panel->assertOk();
    expect((string) $panel->headers->get('Cache-Control'))->toContain('no-store')->toContain('private');

    // Public pages too, while signed in: the header shows the account.
    expect((string) $this->actingAs($user)->get(panelUrl('help'))->headers->get('Cache-Control'))->toContain('no-store');
});

it('sends no-store on the auth screens and the /auth/nexo endpoints', function (string $path) {
    expect((string) $this->get(panelUrl($path))->headers->get('Cache-Control'))->toContain('no-store');
})->with(['login', 'auth/nexo/signed-out', 'auth/nexo/enter']);

it('keeps the response that signs out no-store too', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->post(panelUrl('logout'));

    $response->assertRedirect();
    expect((string) $response->headers->get('Cache-Control'))->toContain('no-store');
});

it('leaves public pages for visitors cacheable as before', function () {
    expect((string) $this->get(panelUrl('/'))->headers->get('Cache-Control'))->not->toContain('no-store');
});
