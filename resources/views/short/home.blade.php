{{-- The root of the short host (H-nexoshort-12). It used to answer «Link not
     found», which says nothing to someone who typed the bare domain. It explains
     what the domain is and points to Nexo Short — still cookieless, noindex and
     without the panel chrome (ADR-001/008): the short host never becomes a
     marketing page. --}}
@php
    $short = config('nexo.short_host');
@endphp
<x-layout :title="__('Short links made with Nexo Short')" :centered="true">
    <h1>{{ __('Short links made with Nexo Short') }}</h1>
    <p class="lede">{{ __(':host is the home of the short links people create with Nexo Short. Each one opens a page: for example, :example.', ['host' => $short, 'example' => $short.'/spring']) }}</p>
    <p class="lede">{{ __('If someone sent you one, open it complete, just as you received it.') }}</p>

    <p class="follow-up">
        <a class="button" href="{{ '//'.config('nexo.panel_host') }}" data-short-home-cta>{{ __('Create your own short links') }}</a>
    </p>

    <div class="links">
        <a href="{{ '//'.$short.'/report' }}">{{ __('Report a link') }}</a>
    </div>
</x-layout>
