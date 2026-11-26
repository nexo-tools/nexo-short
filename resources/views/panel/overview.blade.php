{{-- Statistics of every link (H-nexoshort-09). The numbers used to live only
     behind a «Stats» link on each row of the panel, so with no links there was
     no hint they existed and with many there was no way to compare them. This
     page is the «Estadísticas» of the header nav; each row opens that link's own
     page (links.stats) with the per-day chart and the breakdowns. --}}
@php
    $shortHost = config('nexo.short_host');
    $links = $overview['links'];
@endphp
<x-panel-layout :title="__('Statistics')">
    <div class="mx-auto max-w-5xl px-4 py-10">
        <h1 class="text-2xl font-semibold text-ink">{{ __('Statistics') }}</h1>
        <p class="mt-2 max-w-2xl text-sm text-muted">{{ __('Clicks on your short links. Counted without cookies and without storing anyone\'s IP.') }}</p>

        @if ($links->isEmpty() && $links->currentPage() === 1)
            <div class="mt-8 rounded-2xl border border-dashed border-line px-6 py-10 text-center" data-short-stats-empty>
                <p class="font-medium text-ink">{{ __('No short links yet.') }}</p>
                <p class="mx-auto mt-2 max-w-sm text-sm text-muted">{{ __('Create one and share it: every time someone opens it, the click shows up here.') }}</p>
                <a href="{{ route('panel') }}" class="nexo-btn nexo-btn--primary mt-6">{{ __('Create a short link') }}</a>
            </div>
        @else
            <div class="mt-6 flex flex-wrap gap-4">
                <div class="min-w-32 flex-1 rounded-xl border border-line bg-surface-raised p-4">
                    <div class="text-xs text-muted">{{ __('Clicks in the last :days days', ['days' => $days]) }}</div>
                    <div class="mt-1 text-3xl font-bold tabular-nums text-ink" data-short-stats-recent>{{ number_format($overview['recent']) }}</div>
                </div>
                <div class="min-w-32 flex-1 rounded-xl border border-line bg-surface-raised p-4">
                    <div class="text-xs text-muted">{{ __('Total clicks') }}</div>
                    <div class="mt-1 text-3xl font-bold tabular-nums text-ink" data-short-stats-total>{{ number_format($overview['total']) }}</div>
                </div>
            </div>

            <p class="mt-5">
                @if ($excludeBots)
                    <a href="{{ route('panel.stats') }}" class="inline-flex min-h-11 items-center text-sm font-medium text-link hover:text-link-hover hover:underline">{{ __('Include bots') }}</a>
                @else
                    <a href="{{ route('panel.stats', ['exclude_bots' => 1]) }}" class="inline-flex min-h-11 items-center text-sm font-medium text-link hover:text-link-hover hover:underline">{{ __('Exclude bots') }}</a>
                @endif
            </p>

            <div class="mt-4 overflow-x-auto rounded-2xl border border-line">
                {{-- Same two shapes as the panel table: stacked cards below sm,
                     a table from sm up (mobile-first, STANDARD.md). --}}
                <table class="block w-full text-left text-sm sm:table">
                    <thead class="hidden bg-bg-subtle text-muted sm:table-header-group">
                        <tr>
                            <th class="px-4 py-3 font-medium">{{ __('Short link') }}</th>
                            <th class="px-4 py-3 text-right font-medium">{{ __('Last :days days', ['days' => $days]) }}</th>
                            <th class="px-4 py-3 text-right font-medium">{{ __('Total') }}</th>
                            <th class="px-4 py-3 font-medium"><span class="sr-only">{{ __('Actions') }}</span></th>
                        </tr>
                    </thead>
                    <tbody class="block divide-y divide-line sm:table-row-group">
                        @foreach ($links as $link)
                            <tr class="block px-4 py-3 sm:table-row sm:p-0" data-short-stats-row="{{ $link->slug }}">
                                <td class="block sm:table-cell sm:px-4 sm:py-3">
                                    <span class="font-medium text-ink">{{ $shortHost }}/{{ $link->slug }}</span>
                                    @unless ($link->is_active)
                                        <span class="ml-1 inline-block rounded-full bg-danger-subtle px-2 py-0.5 text-xs font-medium text-danger-subtle-fg">{{ __('Inactive') }}</span>
                                    @endunless
                                    <span class="block break-all text-xs text-muted">{{ \Illuminate\Support\Str::limit($link->target_url, 60) }}</span>
                                </td>
                                <td class="block pt-1 tabular-nums text-muted sm:table-cell sm:px-4 sm:py-3 sm:text-right sm:text-ink">
                                    <span class="sm:hidden">{{ __('Last :days days', ['days' => $days]) }}:</span> {{ number_format($link->clicks_recent) }}
                                </td>
                                <td class="block tabular-nums text-muted sm:table-cell sm:px-4 sm:py-3 sm:text-right sm:text-ink">
                                    <span class="sm:hidden">{{ __('Total') }}:</span> {{ number_format($link->clicks_total) }}
                                </td>
                                <td class="block pt-1 sm:table-cell sm:px-4 sm:py-3">
                                    <a href="{{ route('links.stats', $excludeBots ? [$link, 'exclude_bots' => 1] : $link) }}"
                                       class="inline-flex min-h-11 items-center font-medium text-link hover:text-link-hover hover:underline"
                                       aria-label="{{ __('See the statistics of :link', ['link' => $shortHost.'/'.$link->slug]) }}">{{ __('See detail') }}</a>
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
