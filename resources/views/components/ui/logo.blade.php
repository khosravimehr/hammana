@props(['size' => 'md', 'inverse' => false, 'wordmark' => true])
@php
    $mark = ['sm' => 'size-7', 'md' => 'size-9', 'lg' => 'size-12'][$size] ?? 'size-9';
    $text = ['sm' => 'text-lg', 'md' => 'text-xl', 'lg' => 'text-3xl'][$size] ?? 'text-xl';
@endphp
<span {{ $attributes->merge(['class' => 'inline-flex items-center gap-2.5']) }}>
    {{-- Two interlinked rings: teal (trust) and gold (زر). --}}
    <svg class="{{ $mark }} shrink-0" viewBox="0 0 40 40" fill="none" aria-hidden="true">
        <circle cx="15" cy="20" r="9.5" stroke="{{ $inverse ? '#afdcd3' : '#246e63' }}" stroke-width="3.2"/>
        <circle cx="25" cy="20" r="9.5" stroke="#e2a733" stroke-width="3.2"/>
        <path d="M20 12.2a9.5 9.5 0 0 1 0 15.6" stroke="{{ $inverse ? '#afdcd3' : '#246e63' }}" stroke-width="3.2" stroke-linecap="round"/>
    </svg>
    @if ($wordmark)
        <span class="{{ $text }} font-extrabold tracking-tight {{ $inverse ? 'text-white' : 'text-brand-900' }}">هم‌مانا</span>
    @endif
</span>
