{{-- Self-contained shell for the SHORT host (ADR-001): the root, the report form
     and every error page of the cookieless domain. It loads no panel chrome, no
     token stylesheet and no Vite build, so it inlines its minimal styles. The
     literal hex below is deliberate and allow-listed in NoHardcodedColorsTest;
     the accent is the Nexo violet (--nexo-violet-600/700/300) so the isolation
     does not cost the brand.

     Whoever lands here usually received a link and has never heard of Nexo
     (H-nexoshort-07), so the page follows the visitor without a cookie or a
     script: the theme is the system's (prefers-color-scheme, light by default),
     the language comes from ?lang= or Accept-Language (ShortHostLocale) and the
     language links below change it for this page only. The tab title follows the
     family format «<Página> — Nexo Short». --}}
@props(['title' => null, 'centered' => false])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ \App\Support\NexoChrome::pageTitle($title) }}</title>
    <style>
        :root {
            color-scheme: light dark;
            --bg: #f8fafc; --surface: #ffffff; --text: #0f172a; --muted: #475569;
            --line: #cbd5e1; --link: #6d28d9; --accent: #7c3aed; --accent-hover: #6d28d9;
            --danger: #b91c1c; --ok-bg: #dcfce7; --ok-fg: #14532d; --bad-bg: #fee2e2; --bad-fg: #7f1d1d;
        }
        @media (prefers-color-scheme: dark) {
            :root {
                --bg: #0a0a0a; --surface: #141414; --text: #fafafa; --muted: #a3a3a3;
                --line: #525252; --link: #c4b5fd; --accent: #7c3aed; --accent-hover: #6d28d9;
                --danger: #fca5a5; --ok-bg: #14532d; --ok-fg: #86efac; --bad-bg: #3f1d1d; --bad-fg: #fca5a5;
            }
        }
        * { box-sizing: border-box; }
        body {
            margin: 0; min-height: 100vh; display: flex; flex-direction: column;
            align-items: center; gap: 1.5rem; padding: 2rem 1rem;
            font-family: system-ui, -apple-system, Segoe UI, Roboto, sans-serif;
            background: var(--bg); color: var(--text); line-height: 1.5;
        }
        main { width: 100%; max-width: 34rem; margin: auto 0; }
        body.centered main { text-align: center; }
        h1 { font-size: clamp(1.5rem, 5vw, 2rem); line-height: 1.2; margin: 0 0 1rem; }
        h2 { font-size: 1rem; margin: 1.75rem 0 .5rem; }
        p { margin: 0 0 .75rem; }
        a { color: var(--link); }
        a:focus-visible, button:focus-visible, input:focus-visible, select:focus-visible, textarea:focus-visible {
            outline: 2px solid var(--accent); outline-offset: 2px;
        }
        form { display: flex; flex-direction: column; gap: .9rem; text-align: left; }
        label { display: flex; flex-direction: column; gap: .35rem; font-size: .9rem; color: var(--muted); }
        input, textarea, select {
            min-height: 44px; padding: .6rem .7rem; border-radius: .5rem; border: 1px solid var(--line);
            background: var(--surface); color: var(--text); font-size: 1rem; font-family: inherit;
        }
        /* Safari draws a native select at its own ~23px height and ignores
           min-height: drawn by hand it keeps the 44px target, with a chevron
           made of the theme's own colour (no image, no script). */
        select {
            -webkit-appearance: none; appearance: none; padding-right: 2.25rem;
            background-image: linear-gradient(45deg, transparent 50%, var(--muted) 50%), linear-gradient(135deg, var(--muted) 50%, transparent 50%);
            background-position: right 1.1rem center, right .75rem center;
            background-size: .35rem .35rem; background-repeat: no-repeat;
        }
        button, .button {
            display: inline-flex; align-items: center; justify-content: center; min-height: 44px;
            padding: .65rem 1rem; border: 0; border-radius: .5rem; cursor: pointer; text-decoration: none;
            background: var(--accent); color: #fff; font-size: 1rem; font-weight: 600;
        }
        button:hover, .button:hover { background: var(--accent-hover); }
        .muted { color: var(--muted); font-size: .9rem; }
        .lede { color: var(--muted); }
        .errors { color: var(--danger); font-size: .9rem; margin: 0 0 1rem; padding-left: 1.1rem; }
        .steps { margin: 0; padding-left: 1.25rem; text-align: left; }
        .steps li { margin: 0 0 .5rem; }
        .example { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; word-break: break-all; }
        .links { display: flex; flex-wrap: wrap; justify-content: center; gap: .25rem 1.25rem; margin-top: 1.5rem; font-size: .9rem; }
        .links a { display: inline-flex; align-items: center; min-height: 44px; }
        .locales { display: flex; flex-wrap: wrap; justify-content: center; gap: .25rem 1rem; font-size: .85rem; }
        .locales a { display: inline-flex; align-items: center; min-height: 44px; color: var(--muted); }
        .locales a[aria-current] { color: var(--text); font-weight: 600; text-decoration: none; }
        .pill { display: inline-block; font-size: .8rem; padding: .2rem .6rem; border-radius: 1rem; }
        .pill-on { background: var(--ok-bg); color: var(--ok-fg); }
        .pill-off { background: var(--bad-bg); color: var(--bad-fg); }
        .follow-up { margin-top: 1.5rem; }
        .attribution { font-size: .8rem; }
        .attribution a { display: inline-flex; align-items: center; min-height: 44px; color: var(--muted); text-decoration: none; }
    </style>
</head>
<body @class(['centered' => $centered])>
    <main>{{ $slot }}</main>
    <x-short-locale-links />
    <x-attribution />
</body>
</html>
