<?php

// <x-nexo-sso.login>: the sign-in options of the current auth mode on this
// tool's login screen. It left the nexo-sso-client template in v2.1 (the
// ecosystem's one login component is nexo-ui's <x-nexo-sign-in-options>), and
// stays here, owned by this tool, until the chrome v2 port replaces the login
// screen with it. These tests were the template's AC-AUTHMODE-7 and go away
// with the component.

use Illuminate\Support\Facades\Blade;

beforeEach(function (): void {
    config([
        'nexo-sso.enabled' => true,
        'nexo-sso.issuer' => 'https://nexoid.test',
        'nexo-sso.client_id' => '11111111-2222-3333-4444-555555555555',
        'nexo-sso.auth_mode' => 'local',
        'nexo-sso.transition_until' => '',
    ]);
});

function loginOptionsHtml(): string
{
    return Blade::render('<x-nexo-sso.login><form data-local-form>LOCAL FORM</form></x-nexo-sso.login>');
}

it('AC-AUTHMODE-7: login options — sso shows only "Continue with Nexo ID" and Nexo ID sign-up', function (): void {
    config(['nexo-sso.auth_mode' => 'sso']);

    expect(loginOptionsHtml())->toContain(__('Continue with Nexo ID'))
        ->toContain(route('nexo-sso.redirect'))
        ->toContain('https://nexoid.test/register')
        ->not->toContain('LOCAL FORM');
});

it('AC-AUTHMODE-7: login options — transition puts Nexo ID first, the cutover date, and folds the form', function (): void {
    config(['nexo-sso.auth_mode' => 'transition', 'nexo-sso.transition_until' => '2027-01-31']);
    $this->travelTo(now()->setDate(2026, 12, 1));
    app()->setLocale('es');

    $html = loginOptionsHtml();

    expect(strpos($html, route('nexo-sso.redirect')))->toBeLessThan(strpos($html, 'LOCAL FORM'))
        ->and($html)->toContain('<details')
        ->toContain('Usar email y contraseña')
        ->toContain('1 de febrero de 2027')
        ->toContain('https://nexoid.test/register');
});

it('AC-AUTHMODE-7: login options — local with SSO puts Nexo ID first and the form open', function (): void {
    $html = loginOptionsHtml();

    expect(strpos($html, route('nexo-sso.redirect')))->toBeLessThan(strpos($html, 'LOCAL FORM'))
        ->and($html)->not->toContain('<details')
        ->not->toContain('https://nexoid.test/register');
});

it('AC-AUTHMODE-7: login options — local without SSO is just the form', function (): void {
    config(['nexo-sso.enabled' => false]);

    expect(loginOptionsHtml())->toContain('LOCAL FORM')->not->toContain(__('Continue with Nexo ID'));
});
