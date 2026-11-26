<?php

use App\Models\User;
use App\Notifications\ResetPasswordQueued;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;

it('AC-41: SSO-only mode hides the local login form but keeps the SSO button', function () {
    config(['nexo-sso.auth_mode' => 'sso', 'nexo-sso.enabled' => true]);

    $this->get(panelUrl('login'))
        ->assertOk()
        ->assertSee(__('Continue with Nexo ID'))
        ->assertDontSee('name="password"', false);
});

it('AC-41: SSO-only mode closes the local login POST', function () {
    config(['nexo-sso.auth_mode' => 'sso']);
    $user = User::factory()->create(['password' => Hash::make('secret-password')]);

    $this->post(panelUrl('login'), ['email' => $user->email, 'password' => 'secret-password'])
        ->assertNotFound();
    $this->assertGuest();
});

it('AC-42: SSO-only mode closes local registration', function () {
    config(['nexo-sso.auth_mode' => 'sso']);

    $this->get(panelUrl('register'))->assertNotFound();
    $this->post(panelUrl('register'), [
        'name' => 'X', 'email' => 'x@example.com',
        'password' => 'secret-password-1', 'password_confirmation' => 'secret-password-1',
    ])->assertNotFound();

    expect(User::where('email', 'x@example.com')->exists())->toBeFalse();
});

it('AC-43: local mode shows the local form and local login works', function () {
    config(['nexo-sso.auth_mode' => 'local']);
    $user = User::factory()->create(['password' => Hash::make('secret-password')]);

    $this->get(panelUrl('login'))->assertOk()->assertSee('name="password"', false);

    $this->post(panelUrl('login'), ['email' => $user->email, 'password' => 'secret-password'])
        ->assertRedirect(route('panel'));
    $this->assertAuthenticatedAs($user);
});

it('AC-43: both mode shows the local form and the SSO button together', function () {
    config(['nexo-sso.auth_mode' => 'both', 'nexo-sso.enabled' => true]);

    $this->get(panelUrl('login'))
        ->assertOk()
        ->assertSee('name="password"', false)
        ->assertSee(__('Continue with Nexo ID'));
});

// ---- nexo-sso-client v2 auth modes on this tool's real routes (§2.7) ----

it('AC-AUTHMODE: sso mode sends a guest deep link through Nexo ID and back to itself, never /login', function () {
    config(['nexo-sso.auth_mode' => 'sso']);

    $this->get(panelUrl('panel?page=2'))
        ->assertRedirect(route('nexo-sso.enter', ['to' => '/panel?page=2']));
});

it('AC-AUTHMODE: local mode still sends a guest to /login', function () {
    config(['nexo-sso.auth_mode' => 'local']);

    $this->get(panelUrl('panel'))->assertRedirect(route('login'));
});

it('AC-AUTHMODE: sso mode closes password reset', function () {
    config(['nexo-sso.auth_mode' => 'sso']);

    $this->get(panelUrl('forgot-password'))->assertNotFound();
    $this->post(panelUrl('forgot-password'), ['email' => 'x@example.com'])->assertNotFound();
});

it('AC-AUTHMODE: the landing in sso mode starts through Nexo ID', function () {
    config(['nexo-sso.auth_mode' => 'sso']);

    expect($this->get(panelUrl('/'))->assertOk()->getContent())->toContain(route('nexo-sso.enter'));
});

it('AC-AUTHMODE: transition puts Nexo ID first and folds the password form, with no remember me', function () {
    config(['nexo-sso.auth_mode' => 'transition', 'nexo-sso.transition_until' => now()->addMonth()->format('Y-m-d')]);

    $html = $this->get(panelUrl('login'))->assertOk()->getContent();

    expect(strpos($html, route('nexo-sso.redirect')))->toBeLessThan(strpos($html, 'name="password"'))
        ->and($html)->toContain('<details')
        ->toContain(__('Use email and password'))
        ->not->toContain('name="remember"');
});

it('AC-AUTHMODE: transition refuses the password of an account already linked to Nexo ID', function () {
    config(['nexo-sso.auth_mode' => 'transition', 'nexo-sso.transition_until' => now()->addMonth()->format('Y-m-d')]);
    $user = User::factory()->create(['password' => Hash::make('secret-password')]);
    $user->forceFill(['nexo_id_sub' => 'linked-sub'])->save();

    $this->post(panelUrl('login'), ['email' => $user->email, 'password' => 'secret-password'])
        ->assertSessionHasErrors(['email' => __('This account already signs in with Nexo ID.')]);
    $this->assertGuest();
});

it('AC-AUTHMODE: transition lets an unlinked account in with its password, never remembered, and shows the banner', function () {
    config(['nexo-sso.auth_mode' => 'transition', 'nexo-sso.transition_until' => now()->addMonth()->format('Y-m-d')]);
    $user = User::factory()->create(['password' => Hash::make('secret-password')]);

    $response = $this->post(panelUrl('login'), ['email' => $user->email, 'password' => 'secret-password', 'remember' => 'on']);

    $response->assertRedirect(route('panel'));
    $this->assertAuthenticatedAs($user);
    $remember = collect($response->headers->getCookies())->filter(fn ($cookie) => str_starts_with($cookie->getName(), 'remember_'));
    expect($remember->all())->toBe([]);

    $this->get(panelUrl('panel'))->assertOk()
        ->assertSee('data-nexo-sso-transition-banner', false)
        ->assertSee(__('Link my account'));
});

it('AC-AUTHMODE: an SSO session in transition does not see the banner', function () {
    config(['nexo-sso.auth_mode' => 'transition', 'nexo-sso.transition_until' => now()->addMonth()->format('Y-m-d')]);
    $user = User::factory()->create();

    $this->actingAs($user)->withSession(['nexo_sso.sub' => 'user-sub', 'nexo_sso.checked_at' => now()->getTimestamp()])
        ->get(panelUrl('panel'))->assertOk()
        ->assertDontSee('data-nexo-sso-transition-banner', false);
});

it('AC-AUTHMODE: transition sends GET /register to the Nexo ID sign-up (and back to the panel) and 404s the POST', function () {
    config([
        'nexo-sso.auth_mode' => 'transition',
        'nexo-sso.transition_until' => now()->addMonth()->format('Y-m-d'),
        'nexo-sso.issuer' => 'https://nexoid.test',
    ]);

    // Through the entry with signup=1 (sso-client v2.2): Nexo ID's sign-up, then this panel.
    $this->get(panelUrl('register'))->assertRedirect(route('nexo-sso.enter', ['to' => '/panel', 'signup' => 1]));
    $this->post(panelUrl('register'), ['name' => 'X', 'email' => 'x@example.com'])->assertNotFound();
});

it('AC-AUTHMODE: transition sends no local reset link to a linked account, with the same answer', function () {
    config(['nexo-sso.auth_mode' => 'transition', 'nexo-sso.transition_until' => now()->addMonth()->format('Y-m-d')]);
    Notification::fake();
    $linked = User::factory()->create();
    $linked->forceFill(['nexo_id_sub' => 'linked-sub'])->save();
    $unlinked = User::factory()->create();

    $this->post(panelUrl('forgot-password'), ['email' => $linked->email])
        ->assertSessionHas('status', __('If that email has an account, we sent it a link.'));
    $this->post(panelUrl('forgot-password'), ['email' => $unlinked->email])
        ->assertSessionHas('status', __('If that email has an account, we sent it a link.'));

    Notification::assertNotSentTo($linked, ResetPasswordQueued::class);
    Notification::assertSentTo($unlinked, ResetPasswordQueued::class);
});

it('AC-AUTHMODE: local mode keeps this tool\'s remember me', function () {
    config(['nexo-sso.auth_mode' => 'local']);
    $user = User::factory()->create(['password' => Hash::make('secret-password')]);

    $this->get(panelUrl('login'))->assertSee('name="remember"', false);

    $response = $this->post(panelUrl('login'), ['email' => $user->email, 'password' => 'secret-password', 'remember' => 'on']);
    $remember = collect($response->headers->getCookies())->filter(fn ($cookie) => str_starts_with($cookie->getName(), 'remember_'));
    expect($remember->all())->not->toBe([]);
});
