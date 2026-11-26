<?php

use App\Models\Link;
use App\Models\User;

// H-nexoshort-08: the form talked in jargon («Slug personalizado», an English
// `my-link` placeholder), hid the nxo.li/ prefix and the 3–32 rule until it
// failed, and the browser's own type="url" check rejected «ejemplo.com». It now
// says «Final del link corto», shows the prefix and the rules up front, adds the
// https:// itself, and every message it can show is a sentence of this tool in
// the person's language.

function shortenFormHtml(string $locale = 'en'): string
{
    test()->actingAs(User::factory()->create());

    return test()->get(panelUrl('panel?lang='.$locale))->assertOk()->getContent();
}

it('H-08: names the field «end of the short link», shows the prefix and the rules before failing', function () {
    $html = shortenFormHtml();

    expect($html)
        ->toContain(e(__('End of the short link (optional)')))
        ->toContain('data-short-prefix>'.config('nexo.short_host').'/</span>')
        ->toContain(e(__('From 3 to 32 characters: letters, numbers, hyphens (-) and underscores (_). Leave it empty and we pick one for you.')))
        ->toContain('aria-describedby="custom_slug-help')
        // The browser checks the very rule the server enforces (ReservedSlug).
        ->toContain('pattern="[A-Za-z0-9_\-]{3,32}"')
        ->toContain('minlength="3"')
        ->toContain('maxlength="32"');

    // The destination is a URL keyboard, not type="url" (which refused «ejemplo.com»).
    expect(preg_match('/<input[^>]*id="target_url"[^>]*>/s', $html, $input))->toBe(1);
    expect($input[0])->toContain('inputmode="url"')->not->toContain('type="url"');
});

it('H-08: never says «slug» to the person, in any language', function (string $locale) {
    $html = shortenFormHtml($locale);
    $text = strip_tags(preg_replace('/<(script|style)\b.*?<\/\1>/s', '', $html));

    expect(preg_match('/\bslugs?\b/i', $text))->toBe(0, "The panel shows «slug» in [{$locale}].");
    expect($html)->not->toContain('placeholder="my-link"');
})->with(['es', 'en', 'pt']);

it('H-08: adds https:// to a bare address instead of rejecting it', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post(panelUrl('links'), ['target_url' => 'ejemplo.com/promo'])
        ->assertRedirect(route('panel'))
        ->assertSessionHasNoErrors();

    expect(Link::sole()->target_url)->toBe('https://ejemplo.com/promo');

    $this->actingAs($user)->post(panelUrl('links'), ['target_url' => '  example.org:8080/x  ']);
    expect(Link::query()->latest('id')->first()->target_url)->toBe('https://example.org:8080/x');
});

it('H-08: still rejects every non-web scheme (ADR-005 §3)', function (string $target) {
    $this->actingAs(User::factory()->create())
        ->post(panelUrl('links'), ['target_url' => $target])
        ->assertSessionHasErrors('target_url');

    expect(Link::count())->toBe(0);
})->with([
    'javascript:alert(1)',
    'JavaScript:alert(1)',
    'data:text/html,hi',
    'mailto:ana@example.com',
    'ftp://example.com/file',
    '//evil.example.com',
]);

it('H-08: explains every failure in the person\'s language, without «slug»', function () {
    $user = User::factory()->create();
    Link::factory()->for($user)->create(['slug' => 'taken-one']);
    app()->setLocale('es');

    $cases = [
        [['target_url' => ''], 'target_url', 'Paste the address the short link should open.'],
        [['target_url' => 'javascript:alert(1)'], 'target_url', 'A short link can only open a web page: the address must start with http:// or https://.'],
        [['target_url' => 'https://example.com', 'custom_slug' => 'a b'], 'custom_slug', 'The end of the short link takes 3 to 32 characters: letters, numbers, hyphens (-) and underscores (_).'],
        [['target_url' => 'https://example.com', 'custom_slug' => 'admin'], 'custom_slug', '«:input» is reserved. Choose another ending.'],
        [['target_url' => 'https://example.com', 'custom_slug' => 'taken-one'], 'custom_slug', 'That short link is already taken. Try another ending.'],
    ];

    foreach ($cases as [$payload, $field, $source]) {
        $this->actingAs($user)->withHeader('Accept-Language', 'es')->post(panelUrl('links?lang=es'), $payload)
            ->assertSessionHasErrors($field);
        $message = (string) session('errors')->getBag('default')->first($field);

        expect($message)->toBe(__($source, ['input' => $payload['custom_slug'] ?? ''], 'es'));
        expect($message)->not->toBe($source, "«{$source}» is not translated to Spanish.");
        expect(preg_match('/\bslug\b/i', $message))->toBe(0);
    }
});
