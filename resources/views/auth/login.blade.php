<x-panel-layout :title="__('Sign in to your account')">
    <div class="mx-auto flex w-full max-w-md flex-col justify-center px-4 py-10 sm:py-16">
        <x-nexo-auth-card>
            <h1 class="text-xl font-semibold text-ink">{{ __('Sign in to your account') }}</h1>

            @if ($errors->any())
                <ul role="alert" class="mt-4 list-disc space-y-1 rounded-md bg-danger-subtle py-3 pl-8 pr-3 text-sm text-danger-subtle-fg">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            @endif

            {{-- Nexo ID first; the local form only where the auth mode allows it
                 (nexo-sso-client: <x-nexo-sso.login> decides — hidden in sso,
                 folded in transition, open in local). --}}
            <div class="mt-6">
                <x-nexo-sso.login>
                    <form method="POST" action="{{ route('login') }}" class="space-y-4" x-data="{ sending: false }" @submit="sending = true">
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
                             revoke: local mode only. --}}
                        @if (\App\Services\NexoSso\NexoAuthMode::allowsRemember())
                            <label class="flex items-center gap-2 text-sm text-muted">
                                <input type="checkbox" name="remember" class="rounded border-control text-primary focus:ring-2 focus:ring-ring"> {{ __('Remember me') }}
                            </label>
                        @endif
                        <button type="submit" class="nexo-btn {{ config('nexo-sso.enabled') ? 'nexo-btn--ghost' : 'nexo-btn--primary' }} w-full" :disabled="sending" :aria-busy="sending">{{ __('Sign in') }}</button>
                    </form>

                    <p class="mt-4 text-sm">
                        <a href="{{ route('password.request') }}" class="font-medium text-link hover:text-link-hover hover:underline">{{ __('Forgot your password?') }}</a>
                    </p>
                </x-nexo-sso.login>
            </div>

            @if (\App\Services\NexoSso\NexoAuthMode::allowsLocalRegistration() && config('nexo.allow_registration'))
                <p class="mt-6 text-sm text-muted">
                    {{ __('Don\'t have an account?') }}
                    <a href="{{ route('register') }}" class="font-medium text-link hover:text-link-hover hover:underline">{{ __('Create account') }}</a>
                </p>
            @endif
        </x-nexo-auth-card>
    </div>
</x-panel-layout>
