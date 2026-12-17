{{-- Logo mark: a roofline over three rising bars. Colour = currentColor (the tile sets it).
     Same glyph as scripts/brand/generate-icons.py (favicon, app icons): keep them in step. --}}
@props(['size' => 18])
<svg {{ $attributes->merge(['class' => 'brand-glyph']) }} width="{{ $size }}" height="{{ $size }}" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M3.2 11.6 12 4.2l8.8 7.4" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round"/><rect x="6.3" y="16" width="2.9" height="4.2" rx="1.1" fill="currentColor"/><rect x="10.55" y="13.6" width="2.9" height="6.6" rx="1.1" fill="currentColor"/><rect x="14.8" y="11.4" width="2.9" height="8.8" rx="1.1" fill="currentColor"/></svg>
