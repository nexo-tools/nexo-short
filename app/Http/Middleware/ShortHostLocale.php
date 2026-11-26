<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The short host speaks the visitor's language without a cookie (H-nexoshort-07).
 *
 * Whoever opens a broken nxo.li link usually is not a Nexo user at all: the
 * page used to be in the instance's default language whatever the browser
 * asked for, because the cookieless short stack had no locale step. Order:
 * ?lang= (the language links on the page) → Accept-Language → the app default.
 * It never reads or writes a cookie — the short host stays cookieless
 * (ADR-001/004), and the shared `nexo-lang` cookie lives on the panel's parent
 * domain anyway, so nxo.li never receives it.
 */
class ShortHostLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $supported = array_keys((array) config('nexo.locales', ['es' => 'Español', 'en' => 'English', 'pt' => 'Português']));

        $locale = $request->query('lang');
        if (! is_string($locale) || ! in_array($locale, $supported, true)) {
            $locale = $request->headers->has('Accept-Language') ? $request->getPreferredLanguage($supported) : null;
        }
        if (! is_string($locale) || ! in_array($locale, $supported, true)) {
            $locale = (string) config('app.locale');
        }

        app()->setLocale($locale);

        $response = $next($request);
        $response->headers->set('Vary', 'Accept-Language', false);

        return $response;
    }
}
