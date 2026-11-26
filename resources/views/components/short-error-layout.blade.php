{{-- Error shell of the SHORT host (ADR-001): any error rendered on the cookieless
     domain (a rate-limited /report POST is a 429 there) goes through the same
     self-contained shell as the rest of nxo.li — no chrome, tokens or build.
     Extra links (panel, report channel) go in the slot. --}}
@props(['title', 'message'])
<x-layout :title="$title" :centered="true">
    <h1>{{ $title }}</h1>
    <p class="lede">{{ $message }}</p>
    @unless ($slot->isEmpty())
        <div class="links">{{ $slot }}</div>
    @endunless
</x-layout>
