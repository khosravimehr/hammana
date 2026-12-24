@props(['steps' => [], 'current' => 1])
<nav aria-label="مراحل" {{ $attributes }}>
    <ol class="flex items-center gap-2">
        @foreach ($steps as $i => $label)
            @php $n = $i + 1; $done = $n < $current; $active = $n === $current; @endphp
            <li class="flex flex-1 items-center gap-2 {{ $loop->last ? 'flex-none' : '' }}" @if ($active) aria-current="step" @endif>
                <span class="flex items-center gap-2">
                    <span class="grid size-8 shrink-0 place-items-center rounded-full text-sm font-bold transition
                        {{ $done ? 'bg-brand-700 text-white' : ($active ? 'bg-gold-400 text-stone-900 ring-4 ring-gold-100' : 'bg-stone-100 text-stone-500') }}">
                        @if ($done)<x-ui.icon name="check" class="size-4"/>@else{{ fa_num($n) }}@endif
                    </span>
                    <span class="hidden text-sm font-semibold sm:inline {{ $active ? 'text-stone-900' : 'text-stone-500' }}">{{ $label }}</span>
                </span>
                @unless ($loop->last)
                    <span class="h-0.5 flex-1 rounded {{ $done ? 'bg-brand-600' : 'bg-stone-200' }}"></span>
                @endunless
            </li>
        @endforeach
    </ol>
    <p class="mt-2 text-sm text-stone-500 sm:hidden">مرحله {{ fa_num($current) }} از {{ fa_num(count($steps)) }}: <span class="font-semibold text-stone-800">{{ $steps[$current - 1] ?? '' }}</span></p>
</nav>
