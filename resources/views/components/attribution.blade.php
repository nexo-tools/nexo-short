{{-- Multi-instance attribution footer of the short host (add-branding-footer
     standard). Text and URL are instance config (env); hidden when
     NEXO_ATTRIBUTION_ENABLED=false. A plain anchor — no external request is
     issued by rendering it. With nothing configured it credits the software,
     never the upstream author: an instance someone else deploys must not
     advertise alvarocdev.com. «made with X» / «powered by X» read in the
     visitor's language with X intact, like the panel's nexo-footer. --}}
@if (config('nexo.attribution.enabled'))
    @php
        $attrText = (string) (config('nexo.attribution.text') ?: 'made with Nexo Short');
        if (preg_match('/^\s*(powered by|made with)\s+(.+)$/i', $attrText, $attrParts)) {
            $attrText = __('nexo.footer.'.(strtolower($attrParts[1]) === 'powered by' ? 'powered_by' : 'made_with'), ['name' => trim($attrParts[2])]);
        }
    @endphp
    <footer class="attribution">
        <a href="{{ config('nexo.attribution.url') ?: config('nexo-ecosystem.github_org_url', 'https://github.com/nexo-tools') }}" rel="noopener noreferrer" target="_blank">{{ $attrText }}</a>
    </footer>
@endif
