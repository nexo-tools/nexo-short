{{-- Short-host 404. Every path that is not a live short link lands here (the
     catch-all in routes/short.php). Whoever sees it usually just tapped a link
     somebody sent — so it says what happened and what to do next, in their
     language (H-nexoshort-07), and the report form opens with this link already
     filled in. One message for «never existed» and «turned off»: telling them
     apart would reveal which links once existed. --}}
@php
    $path = trim(request()->path(), '/');
    $short = config('nexo.short_host');
    // Only something that could be a short link pre-fills the report.
    $reportable = preg_match('/^[A-Za-z0-9_-]{1,32}$/', $path) === 1;
    $reportUrl = '//'.$short.'/report'.($reportable ? '?'.http_build_query(['slug' => $path]) : '');
@endphp
<x-layout :title="__('This short link does not work')" :centered="true">
    <h1>{{ __('This short link does not work') }}</h1>
    @if ($reportable)
        <p class="example" data-short-404-link>{{ $short }}/{{ $path }}</p>
    @endif
    <p class="lede">{{ __('It does not exist or it is no longer active: it may have been typed wrong, or whoever created it turned it off.') }}</p>

    <h2>{{ __('What you can do') }}</h2>
    <ol class="steps" data-short-404-steps>
        <li>{{ __('Check that it is written exactly as you received it: capital letters count.') }}</li>
        <li>{{ __('Ask whoever sent it to you for the link again.') }}</li>
        <li>{{ __('If it looks suspicious, let us know and we will review it.') }}</li>
    </ol>

    <div class="links">
        <a href="{{ $reportUrl }}" data-short-report>{{ __('Report this link') }}</a>
        <a href="{{ '//'.$short.'/' }}" data-short-about>{{ __('What is :host?', ['host' => $short]) }}</a>
    </div>
</x-layout>
