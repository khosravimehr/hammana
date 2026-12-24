@props(['tone' => 'info', 'title' => null])
@php
    $tones = [
        'info' => ['bg-brand-50 border-brand-200 text-brand-900', 'info', 'text-brand-600'],
        'success' => ['bg-emerald-50 border-emerald-200 text-emerald-900', 'check-circle', 'text-emerald-600'],
        'warning' => ['bg-gold-50 border-gold-200 text-gold-900', 'warning', 'text-gold-600'],
        'danger' => ['bg-red-50 border-red-200 text-red-900', 'warning', 'text-red-600'],
    ];
    [$box, $icon, $iconColor] = $tones[$tone] ?? $tones['info'];
@endphp
<div role="{{ $tone === 'danger' ? 'alert' : 'status' }}" {{ $attributes->merge(['class' => "flex gap-3 rounded-xl border px-4 py-3 text-sm leading-7 $box"]) }}>
    <x-ui.icon :name="$icon" class="mt-1 size-5 shrink-0 {{ $iconColor }}"/>
    <div class="min-w-0">
        @if ($title)<p class="font-bold">{{ $title }}</p>@endif
        {{ $slot }}
    </div>
</div>
