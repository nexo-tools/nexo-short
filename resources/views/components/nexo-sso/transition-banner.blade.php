{{-- nexo-sso-client: during the `transition` auth mode, tells a person who
     signed in with a local password that the password door closes, and offers
     "Link my account" (/auth/nexo/enter: through Nexo ID and back here, which
     links the account by its verified email). Renders nothing in any other
     case. Place it at the top of the tool's panel (extra classes merge in):

       <x-nexo-sso.transition-banner class="mt-4" /> --}}
@php
    $request = request();
    $show = config('nexo-sso.enabled')
        && $request->hasSession()
        && auth()->check()
        && \App\Services\NexoSso\NexoAuthMode::isTransition()
        && ! \App\Services\NexoSso\NexoSsoSession::isSso($request);
    $cutover = $show ? \App\Services\NexoSso\NexoAuthMode::cutoverLabel() : null;
@endphp
@if ($show)
    <div role="status" {{ $attributes->merge(['class' => 'flex flex-wrap items-center gap-x-3 gap-y-1 rounded-md border border-line bg-surface-raised px-4 py-3 text-sm text-ink']) }} data-nexo-sso-transition-banner>
        <span>{{ $cutover !== null ? __('From :date, sign-in is only with Nexo ID.', ['date' => $cutover]) : __('Soon, sign-in will be only with Nexo ID.') }}</span>
        <a href="{{ route('nexo-sso.enter', ['to' => \App\Services\NexoSso\NexoSsoRequest::currentPath($request)]) }}" class="font-medium text-link hover:text-link-hover hover:underline">{{ __('Link my account') }}</a>
    </div>
@endif
