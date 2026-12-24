@props(['tone' => 'neutral'])
@php
    $tones = [
        'neutral' => 'bg-stone-100 text-stone-700 ring-stone-200',
        'brand' => 'bg-brand-50 text-brand-800 ring-brand-200',
        'success' => 'bg-emerald-50 text-emerald-800 ring-emerald-200',
        'warning' => 'bg-gold-50 text-gold-800 ring-gold-200',
        'danger' => 'bg-red-50 text-red-700 ring-red-200',
    ];
@endphp
<span {{ $attributes->merge(['class' => 'inline-flex shrink-0 items-center gap-1 whitespace-nowrap rounded-full px-2.5 py-0.5 text-xs font-semibold ring-1 ring-inset '.($tones[$tone] ?? $tones['neutral'])]) }}>{{ $slot }}</span>
