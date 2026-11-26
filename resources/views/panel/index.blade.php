{{-- «Cerrar sesión» lives in the account menu and the phone sheet of the
     header (chrome v2, AccountMenuTest): no loose sign-out button here. --}}
@php
    $shortHost = config('nexo.short_host');
    $slugMin = 3;
    $slugMax = 32;
@endphp
<x-panel-layout :title="__('Your short links')">

    {{-- max-w-5xl, not 3xl: the links table needs about 1000px and 3xl gives it
         768, so the "Actions" column fell outside the frame and could only be
         reached by scrolling inside the table. The landing photographs this
         screen — a column cut in half is a defect that ships. --}}
    <div class="mx-auto max-w-5xl px-4 py-10">
        <h1 class="text-2xl font-semibold text-ink">{{ __('Your short links') }}</h1>

        {{-- Transition auth mode only (nexo-sso-client): a password session is
             told the date and offered "Link my account". Renders nothing otherwise. --}}
        <x-nexo-sso.transition-banner class="mt-4" />

        @if (session('status'))
            <p role="status" class="nexo-flash mt-4">{{ session('status') }}</p>
        @endif

        @if ($errors->any())
            <ul role="alert" class="mt-4 list-disc space-y-1 rounded-md bg-danger-subtle py-3 pl-8 pr-3 text-sm text-danger-subtle-fg">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        @endif

        <form method="POST" action="{{ route('links.store') }}" class="mt-6 space-y-4 rounded-2xl border border-line bg-surface-raised p-5 sm:p-6" x-data="{ sending: false }" @submit="sending = true">
            @csrf
            <h2 class="text-base font-semibold text-ink">{{ __('Create a short link') }}</h2>
            {{-- H-nexoshort-08: plain words and the rules up front. The destination
                 is a text field with a URL keyboard, not type="url": the browser
                 rejected «ejemplo.com» with its own message; now the server adds
                 the https:// (StoreLinkRequest). The ending shows its nxo.li/
                 prefix and its rules BEFORE anything fails, and the browser checks
                 the same rules as the server (ReservedSlug::FORMAT). --}}
            <div>
                <label for="target_url" class="block text-sm font-medium text-muted">{{ __('Destination URL') }}</label>
                <input id="target_url" type="text" inputmode="url" autocomplete="url" autocapitalize="off" spellcheck="false"
                       name="target_url" value="{{ old('target_url') }}" placeholder="{{ __('example.com/your-page') }}" required maxlength="2048"
                       aria-describedby="target_url-help @error('target_url') target_url-error @enderror"
                       @error('target_url') aria-invalid="true" @enderror
                       class="mt-1 min-h-11 w-full rounded-md border border-control bg-surface px-3 py-2 text-ink placeholder:text-muted focus:border-ring focus:outline-none focus:ring-2 focus:ring-ring">
                <p id="target_url-help" class="mt-1 text-sm text-muted">{{ __('The page the short link opens. If it does not start with https://, we add it.') }}</p>
                @error('target_url')
                    <p id="target_url-error" class="mt-1 text-sm text-danger">{{ $message }}</p>
                @enderror
            </div>
            <div>
                <label for="custom_slug" class="block text-sm font-medium text-muted">{{ __('End of the short link (optional)') }}</label>
                <div class="mt-1 flex min-h-11 w-full items-stretch overflow-hidden rounded-md border border-control bg-surface focus-within:border-ring focus-within:ring-2 focus-within:ring-ring">
                    <span class="flex shrink-0 items-center border-r border-line bg-bg-subtle px-3 text-sm text-muted" aria-hidden="true" data-short-prefix>{{ $shortHost }}/</span>
                    <input id="custom_slug" type="text" name="custom_slug" value="{{ old('custom_slug') }}" placeholder="{{ __('e.g. spring-sale') }}"
                           minlength="{{ $slugMin }}" maxlength="{{ $slugMax }}" pattern="[A-Za-z0-9_\-]{3,32}"
                           title="{{ __('From 3 to 32 characters: letters, numbers, hyphens (-) and underscores (_).') }}"
                           autocapitalize="off" spellcheck="false"
                           aria-describedby="custom_slug-help @error('custom_slug') custom_slug-error @enderror"
                           @error('custom_slug') aria-invalid="true" @enderror
                           class="min-h-11 min-w-0 flex-1 bg-transparent px-3 py-2 text-ink placeholder:text-muted focus:outline-none">
                </div>
                <p id="custom_slug-help" class="mt-1 text-sm text-muted">{{ __('From 3 to 32 characters: letters, numbers, hyphens (-) and underscores (_). Leave it empty and we pick one for you.') }}</p>
                @error('custom_slug')
                    <p id="custom_slug-error" class="mt-1 text-sm text-danger">{{ $message }}</p>
                @enderror
            </div>
            <button type="submit" class="nexo-btn nexo-btn--primary" :disabled="sending" :aria-busy="sending">{{ __('Create') }}</button>
        </form>

        @if ($links->isEmpty())
            <div class="mt-8 rounded-2xl border border-dashed border-line px-6 py-10 text-center">
                <p class="font-medium text-ink">{{ __('No short links yet.') }}</p>
                <p class="mx-auto mt-2 max-w-sm text-sm text-muted">{{ __('Paste a destination URL in the form above and you will get a short link you can share right away.') }}</p>
                {{-- H-nexoshort-09: with 0 links there was no hint that statistics exist. --}}
                <p class="mx-auto mt-2 max-w-sm text-sm text-muted" data-short-stats-hint>{{ __('Every time someone opens it, the click shows up in your statistics.') }}</p>
                <p class="mt-3">
                    <a href="{{ route('panel.stats') }}" class="inline-flex min-h-11 items-center text-sm font-medium text-link hover:text-link-hover hover:underline">{{ __('See statistics') }}</a>
                </p>
            </div>
        @else
            <div class="mt-8 overflow-x-auto rounded-2xl border border-line">
                {{-- One markup, two shapes (mobile-first, STANDARD.md): below sm
                     each row becomes a stacked card, because a ~990px table on a
                     375px screen only "works" by hiding Status and Actions behind
                     an inner scroll nobody finds. From sm up it is the same
                     four-column table as always. --}}
                <table class="block w-full text-left text-sm sm:table">
                    <thead class="hidden bg-bg-subtle text-muted sm:table-header-group">
                        <tr>
                            <th class="px-4 py-3 font-medium">{{ __('Short link') }}</th>
                            <th class="px-4 py-3 font-medium">{{ __('Target') }}</th>
                            <th class="px-4 py-3 font-medium">{{ __('Status') }}</th>
                            <th class="px-4 py-3 font-medium">{{ __('Actions') }}</th>
                        </tr>
                    </thead>
                    <tbody class="block divide-y divide-line sm:table-row-group">
                        @foreach ($links as $link)
                            @php $shortUrl = request()->getScheme().'://'.config('nexo.short_host').'/'.$link->slug; @endphp
                            <tr class="block px-4 py-3 sm:table-row sm:p-0">
                                <td class="block sm:table-cell sm:whitespace-nowrap sm:px-4 sm:py-3">
                                    <div class="flex items-center gap-2">
                                        <a href="{{ $shortUrl }}" rel="noopener" class="inline-flex min-h-11 items-center font-medium text-link hover:text-link-hover hover:underline">{{ config('nexo.short_host') }}/{{ $link->slug }}</a>
                                        {{-- Silent copy: the label itself is the confirmation, so nothing
                                             pops up over the table on the action people repeat most. --}}
                                        <button type="button"
                                                class="nexo-btn nexo-btn--ghost nexo-btn--sm"
                                                x-data="{ copied: false }"
                                                data-url="{{ $shortUrl }}"
                                                @click="navigator.clipboard?.writeText($el.dataset.url); copied = true; setTimeout(() => copied = false, 1600)">
                                            <span aria-live="polite">
                                                <span x-show="! copied">{{ __('Copy') }}</span>
                                                <span x-show="copied" x-cloak>{{ __('Copied') }}</span>
                                            </span>
                                        </button>
                                    </div>
                                </td>
                                <td class="block break-all pt-1 text-muted sm:table-cell sm:break-normal sm:px-4 sm:py-3">{{ \Illuminate\Support\Str::limit($link->target_url, 40) }}</td>
                                <td class="block pt-2 sm:table-cell sm:px-4 sm:py-3">
                                    @if ($link->is_active)
                                        <span class="inline-block rounded-full bg-success-subtle px-2.5 py-0.5 text-xs font-medium text-success-subtle-fg">{{ __('Active') }}</span>
                                    @else
                                        <span class="inline-block rounded-full bg-danger-subtle px-2.5 py-0.5 text-xs font-medium text-danger-subtle-fg">{{ __('Inactive') }}</span>
                                    @endif
                                </td>
                                <td class="block pt-1 sm:table-cell sm:px-4 sm:py-3">
                                    <div class="flex items-center gap-3">
                                        <a href="{{ route('links.stats', $link) }}" class="inline-flex min-h-11 items-center font-medium text-link hover:text-link-hover hover:underline">{{ __('Stats') }}</a>
                                        @if ($link->is_active)
                                            <form method="POST" action="{{ route('links.deactivate', $link) }}">
                                                @csrf
                                                @method('PATCH')
                                                <button type="submit" class="inline-flex min-h-11 items-center rounded-md px-2 text-xs font-medium text-danger hover:bg-danger-subtle">
                                                    {{ __('Deactivate') }}
                                                </button>
                                            </form>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="mt-6">{{ $links->links() }}</div>
        @endif
    </div>
</x-panel-layout>
