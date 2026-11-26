{{-- Panel-host shell: the full Nexo chrome (header + app-switcher + footer) and
     the built frontend. Used by EVERY panel-host surface (landing, auth, panel,
     stats, legal, help, «sesión cerrada», error pages) — chrome v2 has one
     header for every layout, the same with a session on every page
     (HeaderEverywhereTest). The short host (redirects/report/404) never renders
     this — it stays cookieless and asset-light, isolated from the ecosystem
     chrome (ADR-001, HostChromeIsolationTest).

     SEO props are forwarded to partials/head explicitly: Blade component scope is
     isolated, so a $description set by the page would NOT reach the head on its own.
     `home` marks the landing, whose tab reads «Nexo Short — <tagline>»; every
     other page reads «<Página> — Nexo Short» (PageTitleTest).

     With a session the header carries this tool's own nav — «Links cortos» and
     «Estadísticas» (H-nexoshort-09: the statistics had no place of their own) —
     on every page, so the header is the same everywhere; on a phone the nav
     moves into the sheet. --}}
@props([
    'title' => null,
    'description' => null,
    'noindex' => false,
    'home' => false,
    'seoType' => null,
    'seoImage' => null,
    'seoJsonLd' => null,
])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head', array_filter([
            'title' => $title,
            'description' => $description,
            'noindex' => $noindex,
            'home' => $home,
            'seoType' => $seoType,
            'seoImage' => $seoImage,
            'seoJsonLd' => $seoJsonLd,
        ], fn ($value) => $value !== null))
    </head>
    <body class="flex min-h-screen flex-col bg-bg font-sans text-ink antialiased">
        <a href="#main" class="sr-only focus:not-sr-only focus:absolute focus:left-4 focus:top-4 focus:z-50 focus:rounded-md focus:bg-surface focus:px-4 focus:py-2 focus:text-link">
            {{ __('Skip to content') }}
        </a>

        @auth
            <x-nexo-header>
                <x-slot:nav>
                    <a href="{{ route('panel') }}" class="nexo-header__link" data-short-nav="links"
                       @if (request()->routeIs('panel')) aria-current="page" @endif>{{ __('Short links') }}</a>
                    <a href="{{ route('panel.stats') }}" class="nexo-header__link" data-short-nav="stats"
                       @if (request()->routeIs('panel.stats', 'links.stats')) aria-current="page" @endif>{{ __('Statistics') }}</a>
                </x-slot:nav>
            </x-nexo-header>
        @else
            <x-nexo-header />
        @endauth

        <main id="main" class="flex-1">
            {{ $slot }}
        </main>

        <x-nexo-footer />
    </body>
</html>
