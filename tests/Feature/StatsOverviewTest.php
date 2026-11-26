<?php

use App\Models\Click;
use App\Models\Link;
use App\Models\User;
use App\Services\ClickStats;

// H-nexoshort-09: the statistics had no place of their own — only a «Stats»
// link on each row of the panel, so with 0 links nothing said they existed and
// with many there was no way to compare. Now: «Estadísticas» in the header nav
// on every page (in the phone sheet too), an overview of every link, and each
// row opens that link's own page.

it('H-09: puts «Estadísticas» in the header nav on every signed-in page', function (string $path) {
    $this->actingAs(User::factory()->create());

    $html = $this->followingRedirects()->get(panelUrl($path))->getContent();

    expect(preg_match('#<nav class="nexo-header__nav"[^>]*>.*?href="'.preg_quote(route('panel.stats'), '#').'"#s', $html))
        ->toBe(1, "[{$path}] has no «Estadísticas» in the desktop nav.");
    expect(preg_match('#data-nexo-sheet-nav>.*?href="'.preg_quote(route('panel.stats'), '#').'"#s', $html))
        ->toBe(1, "[{$path}] has no «Estadísticas» in the phone sheet.");
})->with(['panel', 'panel/stats', 'help', '/', 'privacidad', 'no/such/page']);

it('H-09: marks the current section in the nav', function () {
    $user = User::factory()->create();
    $link = Link::factory()->for($user)->create();
    $this->actingAs($user);

    expect($this->get(panelUrl('panel/stats'))->getContent())->toMatch('#data-short-nav="stats"\s+aria-current="page"#');
    expect($this->get(panelUrl("links/{$link->id}/stats"))->getContent())->toMatch('#data-short-nav="stats"\s+aria-current="page"#');
    expect($this->get(panelUrl('panel'))->getContent())->toMatch('#data-short-nav="links"\s+aria-current="page"#');
});

it('H-09: shows no nav to a guest, and the overview asks for a session', function () {
    expect($this->get(panelUrl('/'))->getContent())->not->toContain('data-short-nav');

    $this->get(panelUrl('panel/stats'))->assertRedirect();
});

it('H-09: lists every link of the person with its clicks, most clicked first', function () {
    $user = User::factory()->create();
    $quiet = Link::factory()->for($user)->create(['slug' => 'quiet-one']);
    $busy = Link::factory()->for($user)->create(['slug' => 'busy-one']);
    $old = Link::factory()->for($user)->create(['slug' => 'old-one']);
    Click::factory()->for($busy)->count(3)->create(['device' => 'desktop']);
    Click::factory()->for($busy)->bot()->create();
    Click::factory()->for($old)->create(['device' => 'mobile', 'created_at' => now()->subDays(45)]);

    $someoneElse = Link::factory()->for(User::factory())->create(['slug' => 'not-mine']);
    Click::factory()->for($someoneElse)->count(9)->create();

    $html = $this->actingAs($user)->get(panelUrl('panel/stats'))->assertOk()->getContent();

    expect($html)->not->toContain('not-mine');
    expect(strpos($html, 'data-short-stats-row="busy-one"'))->toBeLessThan(strpos($html, 'data-short-stats-row="old-one"'));
    expect(strpos($html, 'data-short-stats-row="old-one"'))->toBeLessThan(strpos($html, 'data-short-stats-row="quiet-one"'));
    expect($html)->toContain('href="'.route('links.stats', $busy).'"');

    $overview = app(ClickStats::class)->overviewForUser($user);
    expect($overview['total'])->toBe(5)
        ->and($overview['recent'])->toBe(4);
    $rows = collect($overview['links']->items())->keyBy('slug');
    expect($rows['busy-one']->clicks_total)->toBe(4)
        ->and($rows['busy-one']->clicks_recent)->toBe(4)
        ->and($rows['old-one']->clicks_total)->toBe(1)
        ->and($rows['old-one']->clicks_recent)->toBe(0)
        ->and($rows['quiet-one']->clicks_total)->toBe(0);

    $withoutBots = app(ClickStats::class)->overviewForUser($user, excludeBots: true);
    expect($withoutBots['total'])->toBe(4);
    expect(collect($withoutBots['links']->items())->keyBy('slug')['busy-one']->clicks_total)->toBe(3);
});

it('H-09: with no links, the overview says how numbers get there', function () {
    $html = $this->actingAs(User::factory()->create())->get(panelUrl('panel/stats'))->assertOk()->getContent();

    expect($html)->toContain('data-short-stats-empty')
        ->toContain(e(__('Create one and share it: every time someone opens it, the click shows up here.')))
        ->toContain('href="'.route('panel').'"');
});

it('H-09: the empty panel anticipates the statistics', function () {
    $html = $this->actingAs(User::factory()->create())->get(panelUrl('panel'))->assertOk()->getContent();

    expect($html)->toContain('data-short-stats-hint')
        ->toContain(e(__('Every time someone opens it, the click shows up in your statistics.')));
});

it('H-09: a link\'s own page leads back to all the statistics', function () {
    $user = User::factory()->create();
    $link = Link::factory()->for($user)->create(['slug' => 'back-1', 'target_url' => 'https://example.com/long']);

    $this->actingAs($user)->get(panelUrl("links/{$link->id}/stats"))
        ->assertOk()
        ->assertSee('href="'.route('panel.stats').'"', false)
        ->assertSee(e(__('Opens :url', ['url' => 'https://example.com/long'])), false);
});
