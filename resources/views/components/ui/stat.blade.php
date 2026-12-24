@props(['label', 'value', 'hint' => null, 'icon' => null, 'tone' => 'brand', 'mono' => false])
@php
    $iconTone = ['brand' => 'bg-brand-50 text-brand-700', 'gold' => 'bg-gold-50 text-gold-700', 'danger' => 'bg-red-50 text-red-600', 'neutral' => 'bg-stone-100 text-stone-600'][$tone] ?? 'bg-brand-50 text-brand-700';
@endphp
<div {{ $attributes->merge(['class' => 'card flex items-start gap-4 p-5']) }}>
    @if ($icon)<span class="grid size-11 shrink-0 place-items-center rounded-xl {{ $iconTone }}"><x-ui.icon :name="$icon" class="size-6"/></span>@endif
    <div class="min-w-0">
        <p class="text-sm text-stone-500">{{ $label }}</p>
        <p @class(["mt-1 text-2xl font-extrabold text-stone-900", "font-mono tracking-wide" => $mono]) @if ($mono) dir="ltr" lang="en" @endif>{{ $value }}</p>
        @if ($hint)<p class="mt-0.5 text-xs text-stone-500">{{ $hint }}</p>@endif
    </div>
</div>
