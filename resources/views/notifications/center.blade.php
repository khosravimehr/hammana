<div>
    <x-ui.page-header title="اعلان‌ها" description="همه پیام‌های سامانه درباره حساب، درخواست‌ها، پرداخت‌ها و گفت‌وگوها.">
        @if ($unread)<x-ui.button size="sm" variant="secondary" wire:click="markAllRead" target="markAllRead">خواندن همه</x-ui.button>@endif
    </x-ui.page-header>

    <x-ui.card padding="p-0">
        @forelse ($notifications as $n)
            <button type="button" wire:click="open('{{ $n->id }}')" class="flex w-full items-start gap-3 border-b border-stone-100 px-5 py-4 text-right transition last:border-0 hover:bg-stone-50" wire:key="n-{{ $n->id }}">
                <span class="mt-2 size-2 shrink-0 rounded-full {{ $n->read_at ? 'bg-stone-300' : 'bg-gold-400' }}"></span>
                <span class="min-w-0 flex-1">
                    <span class="block text-sm leading-7 {{ $n->read_at ? 'text-stone-600' : 'font-semibold text-stone-900' }}">{{ $n->data['message'] ?? '' }}</span>
                    <span class="block text-xs text-stone-500">{{ \App\Support\Iran\Jalali::ago($n->created_at) }}</span>
                </span>
            </button>
        @empty
            <x-ui.empty icon="bell" title="اعلانی ندارید"/>
        @endforelse
    </x-ui.card>
    <div class="mt-4">{{ $notifications->links() }}</div>
</div>
