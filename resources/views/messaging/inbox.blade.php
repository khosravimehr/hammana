<div>
    <x-ui.page-header title="گفت‌وگوها" description="گفت‌وگو فقط پس از پذیرش درخواست آشنایی و فقط میان همان دو نفر امکان‌پذیر است."/>

    <x-ui.card padding="p-0">
        @forelse ($conversations as $c)
            @php $profile = $profiles[$c->otherId($me)] ?? null; $u = (int) ($unread[$c->id] ?? 0); $msg = $last[$c->id] ?? null; @endphp
            <a href="{{ route('messages.show', $c) }}" class="flex items-center gap-4 border-b border-stone-100 px-5 py-4 transition last:border-0 hover:bg-stone-50" wire:key="conv-{{ $c->id }}">
                <span class="grid size-12 shrink-0 place-items-center rounded-full bg-brand-700 text-lg font-extrabold text-white">{{ mb_substr($profile?->user->first_name ?? '?', 0, 1) }}</span>
                <div class="min-w-0 flex-1">
                    <div class="flex items-center justify-between gap-2">
                        <p class="font-bold text-stone-900">{{ $profile?->user->first_name ?? 'عضو' }}@unless ($c->isOpen())<x-ui.badge class="ms-2">پایان‌یافته</x-ui.badge>@endunless</p>
                        <span class="text-xs text-stone-500">{{ $c->last_message_at ? \App\Support\Iran\Jalali::ago($c->last_message_at) : '' }}</span>
                    </div>
                    <p class="truncate text-sm {{ $u ? 'font-semibold text-stone-800' : 'text-stone-500' }}">
                        @if ($msg){{ $msg->sender_id === $me ? 'شما: ' : '' }}{{ $msg->redacted_at ? 'پیام پاک‌شده' : \Illuminate\Support\Str::limit($msg->body, 80) }}@else هنوز پیامی نیست؛ گفت‌وگو را آغاز کنید. @endif
                    </p>
                </div>
                @if ($u)<span class="grid size-6 shrink-0 place-items-center rounded-full bg-gold-400 text-xs font-bold text-stone-900">{{ fa_num($u) }}</span>@endif
            </a>
        @empty
            <x-ui.empty icon="chat" title="هنوز گفت‌وگویی ندارید" text="وقتی درخواست آشنایی پذیرفته شود، گفت‌وگو اینجا باز می‌شود.">
                <x-ui.button :href="route('discover')" variant="secondary">آشنایی با اعضا</x-ui.button>
            </x-ui.empty>
        @endforelse
    </x-ui.card>
</div>
