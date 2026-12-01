{{-- Browser tab icon: the owner's store logo, or a coffee cup until one is uploaded.
     rescue() keeps error pages rendering even when the database is down. --}}
@php
    $faviconUrl = rescue(fn () => \App\Models\Setting::logoUrl(), null, false)
        ?? 'data:image/svg+xml,' . rawurlencode("<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>☕</text></svg>");
@endphp
<link rel="icon" href="{{ $faviconUrl }}">
<link rel="apple-touch-icon" href="{{ $faviconUrl }}">
