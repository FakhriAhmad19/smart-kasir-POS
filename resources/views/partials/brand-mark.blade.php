{{-- Store logo square next to the store name; falls back to the coffee cup icon. --}}
@php $brandLogoUrl = \App\Models\Setting::logoUrl(); @endphp
<span class="brand-mark{{ $brandLogoUrl ? ' has-logo' : '' }}">
    @if($brandLogoUrl)
        <img src="{{ $brandLogoUrl }}" alt="">
    @else
        <i class="bi bi-cup-hot-fill"></i>
    @endif
</span>
