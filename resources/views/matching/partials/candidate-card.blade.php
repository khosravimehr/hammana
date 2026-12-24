{{-- Discovery card. $card from DiscoveryService::cards(). Never shows last name or contact data. --}}
@php $profile = $card['profile']; $user = $profile->user; @endphp
<article class="card group relative flex flex-col overflow-hidden transition hover:-translate-y-0.5 hover:shadow-(--shadow-raised)" wire:key="card-{{ $profile->public_id }}">
    <a href="{{ route('members.show', $profile) }}" class="relative block aspect-[4/3] bg-gradient-to-br from-brand-700 to-brand-900" aria-label="مشاهده پروفایل {{ $user->first_name }}">
        @if ($card['photo'])
            <img src="{{ $card['photo']->url('thumb') }}" alt="" class="size-full object-cover" loading="lazy">
        @else
            <div class="grid size-full place-items-center">
                <span class="grid size-16 place-items-center rounded-full border-4 border-gold-400/40 text-2xl font-extrabold text-white">{{ mb_substr($user->first_name, 0, 1) }}</span>
            </div>
            @if ($card['has_hidden_photo'])
                <span class="absolute bottom-2 right-2 rounded-full bg-black/40 px-2 py-0.5 text-[11px] text-white">عکس محفوظ</span>
            @endif
        @endif
        @if ($card['assessment'] ?? null)
            <span class="absolute top-2 right-2"><x-ui.badge :tone="$card['assessment'][1]" class="bg-white/95" title="بر پایهٔ ارزیابی تفصیلی">{{ $card['assessment'][0] }}</x-ui.badge></span>
        @elseif ($card['compat'] && $card['compat']['band'])
            <span class="absolute top-2 right-2"><x-ui.badge :tone="$card['compat']['tone']" class="bg-white/95">{{ $card['compat']['band'] }}</x-ui.badge></span>
        @endif
    </a>
    <button type="button" wire:click="toggleFavorite('{{ $profile->public_id }}')" class="absolute top-2 left-2 grid size-9 place-items-center rounded-full bg-white/95 shadow-sm transition hover:scale-105 {{ $card['favorite'] ? 'text-red-500' : 'text-stone-500' }}"
        aria-pressed="{{ $card['favorite'] ? 'true' : 'false' }}" aria-label="{{ $card['favorite'] ? 'حذف از علاقه‌مندی‌ها' : 'افزودن به علاقه‌مندی‌ها' }}">
        <x-ui.icon name="heart" class="size-5 {{ $card['favorite'] ? 'fill-current' : '' }}"/>
    </button>
    <a href="{{ route('members.show', $profile) }}" class="flex flex-1 flex-col gap-2 p-4">
        <div class="flex items-baseline justify-between gap-2">
            <h3 class="flex items-center gap-1.5 font-extrabold text-stone-900">
                {{ $user->first_name }}
                @if ($card['verified'])<x-ui.icon name="shield" class="size-4 text-emerald-600"/><span class="sr-only">هویت تأییدشده</span>@endif
            </h3>
            <span class="text-sm text-stone-500">{{ fa_num($profile->age()) }} ساله</span>
        </div>
        <p class="flex items-center gap-1.5 text-sm text-stone-600"><x-ui.icon name="map-pin" class="size-4 text-brand-600"/>{{ $profile->city?->name }}</p>
        <p class="flex items-center gap-1.5 text-sm text-stone-600"><x-ui.icon name="academic-cap" class="size-4 text-brand-600"/>{{ $profile->education?->label() }}</p>
        <div class="mt-auto flex flex-wrap gap-1.5 pt-1">
            <x-ui.badge>{{ $profile->marital_status?->label() }}</x-ui.badge>
            @unless ($card['verified'])<x-ui.badge tone="warning">احراز نشده</x-ui.badge>@endunless
        </div>
    </a>
</article>
