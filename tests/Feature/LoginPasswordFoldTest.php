<?php

// nexo-sso-client v2.2 + nexo-ui v2.2: in transition, the person who chose
// «Ya tengo una cuenta con otro email» on «¿Primera vez en Nexo Short?» lands
// on /login to type a password — so the «Usar email y contraseña» fold is
// already open. Anyone else meets it folded, as before. The login view passes
// NexoSsoNewAccount::awaitsPasswordSignIn() to <x-nexo-sign-in-options>.

use App\Services\NexoSso\NexoSsoFlows;
use Illuminate\Foundation\Testing\RefreshDatabase;

require_once __DIR__.'/NexoSso/NexoSsoTestSupport.php';

uses(RefreshDatabase::class);

beforeEach(function (): void {
    config([
        'nexo-sso.enabled' => true,
        'nexo-sso.issuer' => 'https://nexoid.test',
        'nexo-sso.client_id' => '11111111-2222-3333-4444-555555555555',
        'nexo-sso.auth_mode' => 'transition',
        'nexo-sso.transition_until' => now()->addMonth()->format('Y-m-d'),
    ]);
});

/** The <details> of the password fold on the login page, or '' when there is none. */
function loginPasswordFold(string $html): string
{
    return preg_match('/<details[^>]*data-nexo-password-fold[^>]*>/', $html, $m) === 1 ? $m[0] : '';
}

it('folds the password form for a visitor of the login in transition', function () {
    $fold = loginPasswordFold($this->get(panelUrl('login'))->assertOk()->getContent());

    expect($fold)->not->toBe('', 'The transition login lost its password fold.')
        ->and($fold)->not->toMatch('/\sopen\b/');
});

it('opens the password fold for whoever chose «I already have an account with another email»', function () {
    nexoSsoFakeProvider(['access_token' => 'fake', 'token_type' => 'Bearer', 'id_token' => nexoSsoIdToken([
        'sub' => 'new-sub',
        'sid' => 'new-sid',
        'email' => 'nexo-person@example.com',
        'email_verified' => true,
        'name' => 'Nexo Person',
    ])]);
    nexoSsoCallback($this, mode: NexoSsoFlows::INTERACTIVE, return: '/panel')
        ->assertRedirect(route('nexo-sso.new-account'));

    // On «¿Primera vez?» but not chosen yet: still folded.
    expect(loginPasswordFold($this->get(panelUrl('login'))->getContent()))->not->toMatch('/\sopen\b/');

    $this->post(route('nexo-sso.new-account.store'), ['choice' => 'existing']);

    expect(loginPasswordFold($this->get(panelUrl('login'))->assertOk()->getContent()))
        ->toMatch('/\sopen\b/', 'The person came to type a password: the fold must be open.');
});
