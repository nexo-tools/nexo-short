{{-- Language links of the short host (H-nexoshort-07). No cookie and no script:
     each link reloads THIS page with ?lang=, keeping its other parameters (the
     report's ?slug=). ShortHostLocale reads it; nothing is remembered. --}}
@php
    $request = request();
    $current = app()->getLocale();
@endphp
<nav class="locales" aria-label="{{ __('nexo.locale.label') }}">
    @foreach ((array) config('nexo.locales') as $code => $name)
        <a href="{{ $request->url().'?'.http_build_query(array_merge($request->query(), ['lang' => $code])) }}"
           hreflang="{{ $code }}" lang="{{ $code }}" @if ($code === $current) aria-current="true" @endif>{{ $name }}</a>
    @endforeach
</nav>
