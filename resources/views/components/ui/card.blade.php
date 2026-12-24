@props(['title' => null, 'description' => null, 'padding' => 'p-5 sm:p-6'])
<section {{ $attributes->merge(['class' => 'card']) }}>
    @if ($title || isset($actions))
        <header class="flex flex-wrap items-start justify-between gap-3 border-b border-stone-100 px-5 py-4 sm:px-6">
            <div>
                @if ($title)<h2 class="text-base font-bold text-stone-900">{{ $title }}</h2>@endif
                @if ($description)<p class="mt-0.5 text-sm text-stone-500">{{ $description }}</p>@endif
            </div>
            @isset($actions)<div class="flex items-center gap-2">{{ $actions }}</div>@endisset
        </header>
    @endif
    <div class="{{ $padding }}">{{ $slot }}</div>
</section>
