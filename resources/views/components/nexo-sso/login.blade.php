{{-- Nexo Short (no longer a nexo-sso-client template file since v2.1: the
     ecosystem's one login component is nexo-ui's <x-nexo-sign-in-options>,
     which replaces this one with the chrome v2 port).
     The sign-in options for this tool's auth mode (§2.7, §5.4).
     Drop it inside the login card and pass the tool's own email+password form
     as the slot; the component decides what shows:

       <x-nexo-sso.login>
           <form method="POST" action="{{ route('login') }}"> … </form>
       </x-nexo-sso.login>

       local       "Continue with Nexo ID" first (if SSO is on), then the form.
       transition  "Continue with Nexo ID" first, a notice with the cutover
                   date, and the form folded under "Use email and password".
                   "Create account" goes to Nexo ID's sign-up.
       sso         only "Continue with Nexo ID" (the slot is not rendered);
                   "Create account" goes to Nexo ID's sign-up.

     The tool's form must hide its own "Remember me" unless
     NexoAuthMode::allowsRemember() (local mode only), and in local mode the
     tool keeps rendering its own "Create account" link. --}}
@php
    $mode = \App\Services\NexoSso\NexoAuthMode::current();
    $ssoOn = (bool) config('nexo-sso.enabled');
    $cutover = \App\Services\NexoSso\NexoAuthMode::cutoverLabel();
    $signUp = \App\Services\NexoSso\NexoAuthMode::registerUrl();
    $hasForm = $slot->isNotEmpty();
@endphp
<div data-nexo-sso-login="{{ $mode }}">
    @if ($ssoOn)
        <a href="{{ route('nexo-sso.redirect') }}" class="nexo-btn nexo-btn--primary w-full">{{ __('Continue with Nexo ID') }}</a>
    @endif

    @if ($mode === \App\Services\NexoSso\NexoAuthMode::TRANSITION)
        <p role="note" class="mt-4 rounded-md border border-line bg-bg-subtle px-3 py-2 text-sm text-muted" data-nexo-sso-cutover>
            {{ $cutover !== null ? __('From :date, sign-in is only with Nexo ID.', ['date' => $cutover]) : __('Soon, sign-in will be only with Nexo ID.') }}
        </p>

        @if ($hasForm)
            <details class="mt-6">
                <summary class="cursor-pointer text-sm font-medium text-link hover:text-link-hover">{{ __('Use email and password') }}</summary>
                <div class="mt-4">{{ $slot }}</div>
            </details>
        @endif
    @elseif ($mode === \App\Services\NexoSso\NexoAuthMode::LOCAL && $hasForm)
        @if ($ssoOn)
            <div class="my-6 h-px bg-line" aria-hidden="true"></div>
        @endif
        {{ $slot }}
    @endif

    @if ($mode !== \App\Services\NexoSso\NexoAuthMode::LOCAL && $signUp !== null)
        <p class="mt-6 text-sm text-muted">
            {{ __('Don\'t have an account?') }}
            <a href="{{ $signUp }}" class="font-medium text-link hover:text-link-hover hover:underline">{{ __('Create account') }}</a>
        </p>
    @endif
</div>
