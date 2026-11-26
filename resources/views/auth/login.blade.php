{{-- Sign-in, chrome v2: «Continuar con Nexo ID» first and the only primary
     button when SSO is on (x-nexo-sign-in-options, STANDARD «Login»,
     LoginNexoIdFirstTest); the local form is its slot, and NEXO_AUTH_MODE
     decides whether it shows (local), folds (transition) or disappears (sso —
     the mode this instance runs). --}}
@php
    $ssoFirst = \App\Support\NexoChrome::ssoSignInUrl() !== null;
@endphp
<x-panel-layout :title="__('Sign in')">
    <div class="mx-auto flex w-full max-w-md flex-col justify-center px-4 py-10 sm:py-16">
        <x-nexo-auth-card>
            <h1 class="text-xl font-semibold text-ink">{{ __('Sign in to your account') }}</h1>

            {{-- H-nexoshort-06: the page used to be one button that never said
                 what Nexo ID is. One line, no jargon. --}}
            @if ($ssoFirst)
                <p class="mt-2 text-sm text-muted" data-short-nexo-id-intro>{{ __('Nexo ID is your one account for every Nexo tool: with the same email and password you sign in to Nexo Short, Nexo Links and the rest.') }}</p>
            @endif

            @if (session('status'))
                <p class="nexo-flash mt-4" role="status">{{ session('status') }}</p>
            @endif

            {{-- A password sign-in that will offer to join an account says so
                 (nexo-sso-client v2.1); renders nothing otherwise. --}}
            <x-nexo-sso.link-notice class="mt-4" />

            {{-- «Ya tengo una cuenta con otro email» (transition): the person
                 came to type a password, so the fold opens by itself
                 (nexo-sso-client v2.2, nexo-ui password-open). --}}
            <x-nexo-sign-in-options class="mt-6" :password-open="\App\Services\NexoSso\NexoSsoNewAccount::awaitsPasswordSignIn(request())">
                <form method="POST" action="{{ route('login') }}" class="space-y-4" x-data="{ sending: false }" @submit="$nextTick(() => sending = true)">
                    @csrf
                    <div>
                        <label for="email" class="block text-sm font-medium text-muted">{{ __('Email') }}</label>
                        <input id="email" type="email" name="email" value="{{ old('email') }}" required autocomplete="username"
                               @error('email') aria-invalid="true" aria-describedby="email-error" @enderror
                               class="mt-1 min-h-11 w-full rounded-md border border-control bg-surface px-3 py-2 text-ink placeholder:text-muted focus:border-ring focus:outline-none focus:ring-2 focus:ring-ring">
                        @error('email')
                            <p id="email-error" class="mt-1 text-sm text-danger">{{ $message }}</p>
                        @enderror
                    </div>
                    <div>
                        <label for="password" class="block text-sm font-medium text-muted">{{ __('Password') }}</label>
                        <input id="password" type="password" name="password" required autocomplete="current-password"
                               @error('password') aria-invalid="true" aria-describedby="password-error" @enderror
                               class="mt-1 min-h-11 w-full rounded-md border border-control bg-surface px-3 py-2 text-ink placeholder:text-muted focus:border-ring focus:outline-none focus:ring-2 focus:ring-ring">
                        @error('password')
                            <p id="password-error" class="mt-1 text-sm text-danger">{{ $message }}</p>
                        @enderror
                    </div>
                    {{-- This tool's own "remember me" is a credential Nexo ID can't
                         revoke: local mode only (NexoChrome → NexoAuthMode). --}}
                    @if (\App\Support\NexoChrome::allowsRemember())
                        <label class="flex min-h-11 items-center gap-2 text-sm text-muted">
                            <input type="checkbox" name="remember" class="rounded border-control text-primary focus:ring-2 focus:ring-ring"> {{ __('Remember me') }}
                        </label>
                    @endif
                    <button type="submit" class="nexo-btn {{ $ssoFirst ? 'nexo-btn--ghost' : 'nexo-btn--primary' }} w-full" :disabled="sending" :aria-busy="sending">{{ __('Sign in') }}</button>

                    <p class="text-sm">
                        <a href="{{ route('password.request') }}" class="inline-flex min-h-11 items-center font-medium text-link hover:text-link-hover hover:underline">{{ __('Forgot your password?') }}</a>
                    </p>
                </form>
            </x-nexo-sign-in-options>
        </x-nexo-auth-card>
    </div>
</x-panel-layout>
