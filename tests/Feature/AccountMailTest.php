<?php

use App\Mail\LinkReported;
use App\Mail\NexoIdLinked;
use App\Mail\PasswordChanged;
use App\Models\User;
use App\Notifications\ResetPasswordQueued;
use App\Notifications\VerifyEmailQueued;
use App\Services\NexoSso\NexoSsoUserResolver;
use Illuminate\Auth\Events\Verified;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;

/** This tool sent no mail at all until 2026-08-02. */
it('AC-MAIL-1: sends a reset link for a local account that forgot its password', function () {
    Notification::fake();

    $user = User::factory()->create(['email' => 'ana@example.com']);

    $this->post(panelUrl('/forgot-password'), ['email' => 'ana@example.com'])->assertRedirect();

    // Before this, a self-hosted instance in local mode had no way back from a
    // forgotten password except the operator editing the database.
    Notification::assertSentTo($user, ResetPasswordQueued::class);
});

it('AC-MAIL-2: answers the same for an address with no account', function () {
    Notification::fake();

    $this->post(panelUrl('/forgot-password'), ['email' => 'nobody@example.com'])
        ->assertRedirect()
        ->assertSessionHas('status');

    // The reply must not tell a stranger which emails have accounts.
    Notification::assertNothingSent();
});

it('AC-MAIL-3: tells the owner when the password is actually changed', function () {
    Mail::fake();

    $user = User::factory()->create(['email' => 'ana@example.com']);
    $token = Password::createToken($user);

    $this->post(panelUrl('/reset-password'), [
        'token' => $token,
        'email' => $user->email,
        'password' => 'a-brand-new-password',
        'password_confirmation' => 'a-brand-new-password',
    ])->assertRedirect();

    Mail::assertQueued(PasswordChanged::class, fn (PasswordChanged $mail): bool => $mail->hasTo('ana@example.com'));
});

it('AC-MAIL-4: mails the operator when a link is reported, and tells the reporter nothing', function () {
    Mail::fake();

    $response = $this->post(shortUrl('/report'), [
        'slug' => 'abc123',
        'reason' => 'spam',
        'note' => 'Sends people to a fake shop.',
    ]);

    $response->assertOk();

    // The report channel stays anonymous: the mail goes to the operator with
    // the command they will want next, never back to whoever reported.
    Mail::assertQueued(LinkReported::class, fn (LinkReported $mail): bool => $mail->hasTo(config('nexo.support_email')));
});

it('AC-MAIL-5: tells the owner the first time Nexo ID is linked, and only then', function () {
    Mail::fake();

    User::factory()->create(['email' => 'ana@example.com']);
    $claims = ['sub' => 'sub-1', 'email' => 'ana@example.com', 'email_verified' => true, 'name' => 'Ana'];

    app(NexoSsoUserResolver::class)->resolve($claims);
    app(NexoSsoUserResolver::class)->resolve($claims);

    Mail::assertQueued(NexoIdLinked::class, fn (NexoIdLinked $mail): bool => $mail->hasTo('ana@example.com'));
    Mail::assertQueuedCount(1);
});

it('AC-MAIL-5: «Link my account» (maybe with another email) tells the owner too, with the password line', function () {
    Mail::fake();

    $user = User::factory()->create(['email' => 'ana@example.com']);
    app(NexoSsoUserResolver::class)->link($user, ['sub' => 'sub-1', 'email' => 'ana.nexo@example.com', 'email_verified' => true]);

    Mail::assertQueued(NexoIdLinked::class, fn (NexoIdLinked $mail): bool => $mail->hasTo('ana@example.com')
        && $mail->how === NexoSsoUserResolver::EXPLICIT);

    $html = (new NexoIdLinked($user, NexoSsoUserResolver::EXPLICIT))->render();
    expect($html)->toContain(e(__('If you did not do this, change your password and write to us: someone who knew your password signed in here and linked the account.')))
        ->not->toContain(e(__('If you did not do this, change your password and write to us: Nexo ID confirmed that this email address is yours, so someone with access to it linked the account.')));
});

it('AC-MAIL-5: in transition and sso the mail never says the password keeps working (a linked account signs in with Nexo ID only)', function (string $mode, string $how) {
    config(['nexo-sso.enabled' => true, 'nexo-sso.auth_mode' => $mode, 'nexo-sso.transition_until' => now()->addMonth()->format('Y-m-d')]);
    $user = User::factory()->create(['email' => 'ana@example.com']);

    $html = (new NexoIdLinked($user, $how))->render();

    expect($html)->toContain(e(__('From now on you sign in here with your Nexo ID — nothing else changed.')))
        ->not->toContain(e(__('From now on you can sign in here with your Nexo ID. Your password keeps working — nothing else changed.')))
        ->not->toContain(e(__('change your password')))
        ->toContain(e($how === NexoSsoUserResolver::EXPLICIT
            ? __('If you did not do this, write to us: someone who knew your password signed in here and linked the account.')
            : __('If you did not do this, write to us: Nexo ID confirmed that this email address is yours, so someone with access to it linked the account.')));
})->with([
    'transition, explicit' => ['transition', NexoSsoUserResolver::EXPLICIT],
    'sso, by email' => ['sso', NexoSsoUserResolver::BY_EMAIL],
]);

it('AC-MAIL-5: the by-email line says Nexo ID confirmed the address, with no «identity provider» jargon', function (string $mode, string $locale, string $expected) {
    config(['nexo-sso.enabled' => true, 'nexo-sso.auth_mode' => $mode, 'nexo-sso.transition_until' => now()->addMonth()->format('Y-m-d')]);
    $user = User::factory()->create(['email' => 'ana@example.com']);

    $html = html_entity_decode((new NexoIdLinked($user, NexoSsoUserResolver::BY_EMAIL))->locale($locale)->render());

    expect($html)->toContain($expected)
        ->not->toMatch('/identity provider|proveedor de identidad|provedor de identidade/i');
})->with([
    'sso, es' => ['sso', 'es', 'Nexo ID confirmó que ese correo es tuyo'],
    'local, es' => ['local', 'es', 'cambia tu contraseña y escríbenos: Nexo ID confirmó que ese correo es tuyo'],
    'transition, en' => ['transition', 'en', 'Nexo ID confirmed that this email address is yours'],
    'sso, pt' => ['sso', 'pt', 'o Nexo ID confirmou que esse e-mail é seu'],
]);

it('AC-MAIL-5: in Spanish the mail says «unir», as every screen does («Unir mi cuenta»), never «vincular»', function (string $mode, string $how) {
    config(['nexo-sso.enabled' => true, 'nexo-sso.auth_mode' => $mode, 'nexo-sso.transition_until' => now()->addMonth()->format('Y-m-d')]);
    $user = User::factory()->create(['email' => 'ana@example.com']);

    $mail = (new NexoIdLinked($user, $how))->locale('es');
    $html = html_entity_decode($mail->render());

    $mail->assertHasSubject('Tu cuenta quedó unida a Nexo ID');
    expect($html)->toContain('Tu cuenta quedó unida a Nexo ID')
        ->not->toMatch('/vincul/iu');
})->with([
    'local, by email' => ['local', NexoSsoUserResolver::BY_EMAIL],
    'transition, explicit' => ['transition', NexoSsoUserResolver::EXPLICIT],
    'sso, by email' => ['sso', NexoSsoUserResolver::BY_EMAIL],
]);

it('AC-MAIL-6: a new local account gets the verification link without asking for it', function () {
    Notification::fake();
    config(['nexo.allow_registration' => true]);

    $this->post(panelUrl('register'), [
        'name' => 'Ada Lovelace',
        'email' => 'ada@example.com',
        'password' => 'secret-password-1',
        'password_confirmation' => 'secret-password-1',
    ])->assertRedirect(route('panel'));

    // The framework only mails on Registered when the user is MustVerifyEmail;
    // without it the link existed but nobody received it unless they asked twice.
    Notification::assertSentTo(User::where('email', 'ada@example.com')->firstOrFail(), VerifyEmailQueued::class);
});

it('AC-MAIL-6: the signed link verifies the address once', function () {
    Event::fake([Verified::class]);

    $user = User::factory()->unverified()->create();
    $url = URL::temporarySignedRoute('verification.verify', now()->addHour(), [
        'id' => $user->getKey(),
        'hash' => sha1($user->getEmailForVerification()),
    ]);

    $this->actingAs($user)->get($url)->assertRedirect(route('panel'));

    expect($user->fresh()?->hasVerifiedEmail())->toBeTrue();
    Event::assertDispatchedTimes(Verified::class, 1);
});
