@props(['icon' => 'info', 'title', 'text' => null])
<div {{ $attributes->merge(['class' => 'flex flex-col items-center px-6 py-10 text-center']) }}>
    <span class="grid size-12 place-items-center rounded-2xl bg-sand-100 text-brand-700"><x-ui.icon :name="$icon" class="size-6"/></span>
    <p class="mt-4 font-bold text-stone-800">{{ $title }}</p>
    @if ($text)<p class="mt-1 max-w-sm text-sm leading-7 text-stone-500">{{ $text }}</p>@endif
    @if ($slot->isNotEmpty())<div class="mt-4">{{ $slot }}</div>@endif
</div>
