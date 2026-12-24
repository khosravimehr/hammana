@props([
    'name',
    'label' => null,
    'hint' => null,
    'rows' => 4,
    'maxlength' => null,    // shows a live character counter
])
@php
    $id = 'f-'.str_replace('.', '-', $name);
    $invalid = $errors->has($name);
@endphp
<div {{ $attributes->only('class')->merge(['class' => 'space-y-1.5']) }} @if ($maxlength) x-data="{ n: ($wire.get('{{ $name }}') || '').length }" @endif>
    @if ($label)
        <div class="flex items-baseline justify-between gap-3">
            <label for="{{ $id }}" class="block text-sm font-semibold text-stone-700">{{ $label }}</label>
            @if ($maxlength)<span class="text-xs tabular-nums text-stone-400" x-text="n.toLocaleString('fa-IR') + ' / {{ fa_num($maxlength) }}'"></span>@endif
        </div>
    @endif
    <textarea id="{{ $id }}" wire:model="{{ $name }}" rows="{{ $rows }}"
        @if ($maxlength) maxlength="{{ $maxlength }}" x-on:input="n = $event.target.value.length" @endif
        aria-invalid="{{ $invalid ? 'true' : 'false' }}"
        @if ($hint || $invalid) aria-describedby="{{ $id }}-desc" @endif
        {{ $attributes->except('class')->merge(['class' => 'field leading-7'.($invalid ? ' field-invalid' : '')]) }}></textarea>
    @if ($invalid)
        <p id="{{ $id }}-desc" class="flex items-start gap-1.5 text-sm text-red-600"><x-ui.icon name="warning" class="mt-0.5 size-4 shrink-0"/>{{ $errors->first($name) }}</p>
    @elseif ($hint)
        <p id="{{ $id }}-desc" class="text-sm text-stone-500">{{ $hint }}</p>
    @endif
</div>
