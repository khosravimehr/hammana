@props([
    'name',                 // wire:model property and error key
    'label' => null,
    'options' => [],        // value => label
    'placeholder' => 'انتخاب کنید',
    'hint' => null,
    'live' => false,
])
@php
    $id = 'f-'.str_replace('.', '-', $name);
    $invalid = $errors->has($name);
@endphp
<div {{ $attributes->only('class')->merge(['class' => 'space-y-1.5']) }}>
    @if ($label)
        <label for="{{ $id }}" class="block text-sm font-semibold text-stone-700">{{ $label }}</label>
    @endif
    <select id="{{ $id }}" @if ($live) wire:model.live="{{ $name }}" @else wire:model="{{ $name }}" @endif
        aria-invalid="{{ $invalid ? 'true' : 'false' }}"
        @if ($hint || $invalid) aria-describedby="{{ $id }}-desc" @endif
        {{ $attributes->except('class')->merge(['class' => 'field pe-9'.($invalid ? ' field-invalid' : '')]) }}>
        @if ($placeholder !== null)<option value="">{{ $placeholder }}</option>@endif
        @foreach ($options as $value => $text)
            <option value="{{ $value }}">{{ $text }}</option>
        @endforeach
    </select>
    @if ($invalid)
        <p id="{{ $id }}-desc" class="flex items-start gap-1.5 text-sm text-red-600"><x-ui.icon name="warning" class="mt-0.5 size-4 shrink-0"/>{{ $errors->first($name) }}</p>
    @elseif ($hint)
        <p id="{{ $id }}-desc" class="text-sm text-stone-500">{{ $hint }}</p>
    @endif
</div>
