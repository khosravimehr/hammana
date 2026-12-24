@props(['title', 'description' => null])
<div {{ $attributes->merge(['class' => 'mb-6 flex flex-wrap items-end justify-between gap-4']) }}>
    <div>
        <h1 class="text-2xl font-extrabold text-stone-900">{{ $title }}</h1>
        @if ($description)<p class="mt-1 text-stone-500">{{ $description }}</p>@endif
    </div>
    @if ($slot->isNotEmpty())<div class="flex flex-wrap items-center gap-2">{{ $slot }}</div>@endif
</div>
