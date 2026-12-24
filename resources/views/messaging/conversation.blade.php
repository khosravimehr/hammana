<div wire:poll.5s>
    <a href="{{ route('messages.index') }}" class="mb-4 inline-flex items-center gap-1 text-sm font-semibold text-brand-700 hover:underline">
        <x-ui.icon name="arrow-left" class="size-4 rotate-180"/>همه گفت‌وگوها
    </a>

    <div class="card flex h-[calc(100vh-12rem)] min-h-[28rem] flex-col overflow-hidden">
        <header class="flex flex-wrap items-center justify-between gap-3 border-b border-stone-100 px-5 py-3">
            <div class="flex items-center gap-3">
                <span class="grid size-10 place-items-center rounded-full bg-brand-700 font-extrabold text-white">{{ mb_substr($other?->user->first_name ?? '?', 0, 1) }}</span>
                <div>
                    <p class="font-bold text-stone-900">{{ $other?->user->first_name }}</p>
                    <p class="text-xs text-stone-500">{{ $conversation->isOpen() ? 'آشنایی فعال' : 'آشنایی پایان یافته؛ فقط سابقه' }}</p>
                </div>
            </div>
            @if ($conversation->isOpen())
                <div class="flex flex-wrap gap-1">
                    @if ($other)<x-ui.button size="sm" variant="ghost" :href="route('members.show', $other)">پروفایل و گزارش</x-ui.button>@endif
                    <x-ui.button size="sm" variant="ghost" wire:click="$set('showEnd', true)">پایان آشنایی</x-ui.button>
                    <x-ui.button size="sm" variant="ghost" class="text-red-700" wire:click="block" wire:confirm="این عضو مسدود و آشنایی بسته شود؟">مسدود کردن</x-ui.button>
                </div>
            @endif
        </header>

        <div class="flex flex-1 flex-col gap-2 overflow-y-auto bg-sand-50 px-4 py-4" x-data x-init="$el.scrollTop = $el.scrollHeight" x-on:livewire:updated.window="$el.scrollTop = $el.scrollHeight" aria-live="polite">
            @forelse ($messages as $m)
                @php $mine = $m->sender_id === $me; @endphp
                <div @class(['max-w-[80%] rounded-2xl px-4 py-2 text-sm leading-7 shadow-xs', 'self-start bg-brand-700 text-white rounded-br-sm' => $mine, 'self-end bg-white text-stone-800 rounded-bl-sm' => ! $mine]) wire:key="m-{{ $m->id }}">
                    @if ($m->redacted_at)<p class="italic opacity-70">این پیام با حذف حساب فرستنده پاک شده است.</p>@else<p class="whitespace-pre-line break-words">{{ $m->body }}</p>@endif
                    <p @class(['mt-0.5 flex items-center gap-1 text-[11px]', 'text-brand-100' => $mine, 'text-stone-400' => ! $mine])>
                        {{ fa_date($m->created_at, 'H:i') }} · {{ fa_date($m->created_at, 'j F') }}
                        @if ($mine)<span>{{ $m->read_at ? '· خوانده شد' : '· ارسال شد' }}</span>@endif
                    </p>
                </div>
            @empty
                <div class="m-auto max-w-sm text-center text-sm leading-7 text-stone-500">
                    <p class="font-semibold text-stone-700">گفت‌وگوی شما آغاز شد</p>
                    <p>محترمانه و صادقانه گفت‌وگو کنید. پیش از اطمینان کامل، اطلاعات تماس یا مالی خود را در میان نگذارید.</p>
                </div>
            @endforelse
        </div>

        @if ($notice)
            <x-ui.alert :tone="$noticeTone" class="mx-4 mb-2">{{ $notice }}</x-ui.alert>
        @endif

        @if ($conversation->isOpen())
            <form wire:submit="send" class="flex items-end gap-2 border-t border-stone-100 bg-white p-3">
                <label for="msg-body" class="sr-only">پیام</label>
                <textarea id="msg-body" wire:model="body" rows="1" maxlength="2000" class="field max-h-32 min-h-11 resize-none" placeholder="پیام خود را بنویسید…"
                    x-on:keydown.enter="if (! $event.shiftKey) { $event.preventDefault(); $wire.send() }"></textarea>
                <x-ui.button type="submit" target="send" icon="arrow-left">ارسال</x-ui.button>
            </form>
        @endif
    </div>

    <x-ui.modal model="showEnd" title="پایان آشنایی">
        <p class="text-sm leading-7 text-stone-600">آشنایی و این گفت‌وگو پایان می‌یابد و به {{ $other?->user->first_name }} اطلاع داده می‌شود. سابقه پیام‌ها برای هر دو باقی می‌ماند.</p>
        <x-slot:footer>
            <x-ui.button variant="secondary" size="sm" x-on:click="open = false">انصراف</x-ui.button>
            <x-ui.button size="sm" variant="danger" wire:click="endIntroduction" target="endIntroduction">پایان آشنایی</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>
</div>
