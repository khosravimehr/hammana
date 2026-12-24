@props([
    'variant' => 'primary',   // primary | secondary | ghost | danger | gold
    'size' => 'md',           // sm | md | lg
    'href' => null,
    'type' => 'button',
    'target' => null,         // Livewire action name: shows a spinner and disables while it runs
    'icon' => null,
    'block' => false,
])
@php
    $variants = [
        'primary' => 'bg-brand-700 text-white hover:bg-brand-800 shadow-sm shadow-brand-900/10',
        'secondary' => 'bg-white text-stone-800 border border-stone-300 hover:bg-stone-50 hover:border-stone-400',
        'ghost' => 'text-stone-700 hover:bg-stone-100',
        'danger' => 'bg-red-600 text-white hover:bg-red-700 shadow-sm',
        'gold' => 'bg-gold-400 text-stone-900 hover:bg-gold-300 shadow-sm shadow-gold-700/20',
    ];
    $sizes = [
        'sm' => 'h-9 px-3.5 text-sm gap-1.5',
        'md' => 'h-11 px-5 text-[0.95rem] gap-2',
        'lg' => 'h-13 px-7 text-base gap-2.5',
    ];
    $classes = 'inline-flex items-center justify-center rounded-xl font-semibold transition select-none disabled:opacity-60 disabled:cursor-not-allowed '
        .($variants[$variant] ?? $variants['primary']).' '.($sizes[$size] ?? $sizes['md']).($block ? ' w-full' : '');
@endphp
@if ($href)
    <a href="{{ $href }}" {{ $attributes->merge(['class' => $classes]) }}>
        @if ($icon)<x-ui.icon :name="$icon" class="size-5 shrink-0"/>@endif
        {{ $slot }}
    </a>
@else
    <button type="{{ $type }}" {{ $attributes->merge(['class' => $classes]) }}
        @if ($target) wire:loading.attr="disabled" wire:target="{{ $target }}" @endif>
        @if ($target)
            <svg wire:loading wire:target="{{ $target }}" class="size-4 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-opacity=".25" stroke-width="3"/><path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="3" stroke-linecap="round"/></svg>
        @endif
        @if ($icon)<span class="inline-flex" @if ($target) wire:loading.remove wire:target="{{ $target }}" @endif><x-ui.icon :name="$icon" class="size-5 shrink-0"/></span>@endif
        {{ $slot }}
    </button>
@endif
