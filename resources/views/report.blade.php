{{-- Public abuse report on the short host (ADR-005 §7). It opens with the link
     already filled in when it comes from the broken-link page (?slug=), and the
     reasons read in the visitor's language (H-nexoshort-07: they were English
     literals from config). The stored value is still the reason key. --}}
<x-layout :title="__('Report a link')">
    <h1>{{ __('Report a link') }}</h1>

    @if ($sent)
        <p class="pill pill-on" role="status">{{ __('Thank you — your report has been received.') }}</p>
        <p class="follow-up"><a href="{{ '//'.config('nexo.panel_host') }}">{{ \App\Support\NexoChrome::brand() }}</a></p>
    @else
        <p class="lede">{{ __('Tell us which short link and why. We review every report; the form is anonymous.') }}</p>

        @if ($invalid)
            <p class="errors" role="alert">{{ __('Please provide the link and a reason.') }}</p>
        @endif

        <form method="POST" action="/report">
            <label>
                {{ __('Short link') }}
                <input type="text" name="slug" value="{{ $slug }}" required maxlength="32" placeholder="{{ __('the part after :host/', ['host' => config('nexo.short_host')]) }}" autocapitalize="off" spellcheck="false">
            </label>
            <label>
                {{ __('Reason') }}
                <select name="reason" required>
                    @foreach ($reasons as $key => $label)
                        <option value="{{ $key }}">{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label>
                {{ __('Details (optional)') }}
                <textarea name="note" rows="3" maxlength="500"></textarea>
            </label>
            <button type="submit">{{ __('Submit report') }}</button>
        </form>
    @endif
</x-layout>
