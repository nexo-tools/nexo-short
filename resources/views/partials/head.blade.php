<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">

{{-- One component emits title/description/canonical/OG/twitter/hreflang/theme-color
     /JSON-LD for every panel page (nexo-ui standard). It replaces the SEO head the
     landing used to inline, which is exactly the per-page drift the component kills.
     Pages forward $title/$description/$noindex/$seo* through panel-layout — Blade
     component scope is isolated, so nothing reaches this partial by itself. --}}
{{-- Tab titles (STANDARD «Títulos», PageTitleTest): the landing reads «Nexo Short
     — <tagline>», every other page «<Página> — Nexo Short». The brand is the
     registry name (NexoChrome::brand()), never APP_NAME. --}}
<x-nexo-seo
    :title="($home ?? false) ? \App\Support\NexoChrome::homeTitle($title ?? null) : \App\Support\NexoChrome::pageTitle($title ?? null)"
    :description="$description ?? __('Open source URL shortener: short links on your own domain, cookieless click metrics, privacy by design, self-hostable.')"
    :site-name="\App\Support\NexoChrome::brand()"
    :image="$seoImage ?? '/og-image.png'"
    :type="$seoType ?? 'website'"
    :noindex="$noindex ?? false"
    {{-- A page with its own structured data replaces the generic WebSite block
         instead of stacking a second one crawlers have to disambiguate. --}}
    :jsonld="! ($noindex ?? false) && ! isset($seoJsonLd)"
/>

@isset($seoJsonLd)
    <script type="application/ld+json">{!! json_encode($seoJsonLd, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
@endisset

<link rel="icon" href="/favicon.ico" sizes="48x48">
<link rel="icon" href="/favicon.svg" type="image/svg+xml">
<link rel="apple-touch-icon" href="/apple-touch-icon.png">
<link rel="manifest" href="/site.webmanifest">

@include('partials.theme-init')

@include('partials.beacon')

{{-- The self-hosted family face (design.md). Building the woff2 files is not
     enough: @vite does not emit their @font-face, Vite::fonts() does — without
     this line the browser downloads nothing and everything falls back to the
     system stack. It renders a preload + an inline <style>, which the panel CSP
     already covers (font-src 'self', style-src 'unsafe-inline'). --}}
{{ Vite::fonts() }}

@vite(['resources/css/app.css', 'resources/js/app.js'])
