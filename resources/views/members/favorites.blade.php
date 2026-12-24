<div>
    <x-ui.page-header title="علاقه‌مندی‌ها" description="پروفایل‌هایی که ذخیره کرده‌اید و اعضایی که مسدود کرده‌اید."/>

    <div class="mb-5 flex gap-2" role="tablist">
        @foreach (['favorites' => 'علاقه‌مندی‌ها', 'blocked' => 'مسدودشده‌ها'] as $key => $label)
            <button type="button" role="tab" wire:click="$set('tab', '{{ $key }}')" aria-selected="{{ $tab === $key ? 'true' : 'false' }}" @class([
                'rounded-xl px-4 py-2 text-sm font-semibold transition',
                'bg-brand-700 text-white' => $tab === $key,
                'bg-white text-stone-600 ring-1 ring-stone-200 hover:text-stone-900' => $tab !== $key,
            ])>{{ $label }}</button>
        @endforeach
    </div>

    @if ($tab === 'favorites')
        @if ($cards === [])
            <x-ui.card>
                <x-ui.empty icon="heart" title="هنوز پروفایلی ذخیره نکرده‌اید" text="در صفحه آشنایی با اعضا، روی قلب هر پروفایل بزنید تا اینجا ذخیره شود.">
                    <x-ui.button :href="route('discover')" variant="secondary">آشنایی با اعضا</x-ui.button>
                </x-ui.empty>
            </x-ui.card>
        @else
            <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ($cards as $card)
                    @include('matching.partials.candidate-card', ['card' => $card])
                @endforeach
            </div>
        @endif
        @if ($unavailable > 0)
            <p class="mt-4 text-sm text-stone-500">{{ fa_num($unavailable) }} پروفایل ذخیره‌شده دیگر در دسترس نیست.</p>
        @endif
    @else
        <x-ui.card padding="p-0">
            @forelse ($blocked as $profile)
                <div class="flex items-center justify-between gap-3 border-b border-stone-100 px-5 py-3 last:border-0" wire:key="blk-{{ $profile->public_id }}">
                    <span class="font-semibold text-stone-800">{{ $profile->user->first_name }}</span>
                    <x-ui.button size="sm" variant="secondary" wire:click="unblock('{{ $profile->public_id }}')" wire:confirm="مسدودسازی برداشته شود؟">برداشتن مسدودسازی</x-ui.button>
                </div>
            @empty
                <x-ui.empty icon="ban" title="عضوی را مسدود نکرده‌اید"/>
            @endforelse
        </x-ui.card>
    @endif
</div>
