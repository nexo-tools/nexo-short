<?php

// The "signed out" screen is the last thing a person sees of this tool; it has
// to be in the language they chose across the ecosystem (nexo-lang cookie).

it('renders the signed-out screen in the language of the nexo-lang cookie', function (string $locale, string $text) {
    $this->withUnencryptedCookie('nexo-lang', $locale)
        ->get(panelUrl('auth/nexo/signed-out'))
        ->assertOk()
        ->assertSee($text);
})->with([
    ['es', 'Cerraste sesión en todo Nexo'],
    ['pt', 'Você saiu de todo o Nexo'],
    ['en', 'You signed out of all of Nexo'],
]);
