<div>
    <x-ui.page-header title="درخواست‌های آشنایی" description="درخواست‌هایی که فرستاده‌اید یا دریافت کرده‌اید و آشنایی‌های فعال شما.">
        <a href="{{ route('credits') }}" class="flex items-center gap-2 rounded-xl bg-white px-4 py-2 text-sm font-semibold text-stone-700 ring-1 ring-stone-200 hover:ring-brand-300">
            اعتبار معرفی: <span class="text-lg font-extrabold text-brand-800">{{ fa_num($credits) }}</span>
        </a>
    </x-ui.page-header>

    @if ($notice)
        <x-ui.alert :tone="$noticeTone" class="mb-6">{{ $notice }}</x-ui.alert>
    @endif

    <div class="mb-5 overflow-x-auto">
        <div class="flex min-w-max gap-2" role="tablist">
            @foreach ($tabs as $key => $label)
                <button type="button" role="tab" wire:click="$set('tab', '{{ $key }}')" aria-selected="{{ $tab === $key ? 'true' : 'false' }}" @class([
                    'flex items-center gap-1.5 rounded-xl px-3.5 py-2 text-sm font-semibold transition',
                    'bg-brand-700 text-white' => $tab === $key,
                    'bg-white text-stone-600 ring-1 ring-stone-200 hover:text-stone-900' => $tab !== $key,
                ])>
                    {{ $label }}
                    @if ($counts[$key])<span @class(['rounded-full px-1.5 text-xs', 'bg-white/20' => $tab === $key, 'bg-gold-100 text-gold-800' => $tab !== $key])>{{ fa_num($counts[$key]) }}</span>@endif
                </button>
            @endforeach
        </div>
    </div>

    <div wire:loading.class="opacity-60" class="space-y-3 transition">
        @forelse ($requests as $request)
            @php
                $otherId = $request->otherParty($me);
                $card = $cards[$otherId] ?? null;
                $incoming = $request->recipient_id === $me;
            @endphp
            <div class="card flex flex-col gap-4 p-4 sm:flex-row sm:items-center" wire:key="req-{{ $request->id }}">
                <div class="flex min-w-0 flex-1 items-center gap-4">
                    <div class="size-16 shrink-0 overflow-hidden rounded-2xl bg-gradient-to-br from-brand-700 to-brand-900">
                        @if ($card && $card['photo'])
                            <img src="{{ $card['photo']->url('thumb') }}" alt="" class="size-full object-cover">
                        @else
                            <span class="grid size-full place-items-center text-xl font-extrabold text-white">{{ $card ? mb_substr($card['profile']->user->first_name, 0, 1) : '?' }}</span>
                        @endif
                    </div>
                    <div class="min-w-0">
                        @if ($card)
                            @if ($request->status->isActive())
                                <a href="{{ route('members.show', $card['profile']) }}" class="font-bold text-stone-900 hover:text-brand-700">{{ $card['profile']->user->first_name }}</a>
                            @else
                                <span class="font-bold text-stone-900">{{ $card['profile']->user->first_name }}</span>
                            @endif
                            <span class="text-sm text-stone-500">· {{ fa_num($card['profile']->age()) }} ساله · {{ $card['profile']->city?->name }}</span>
                        @else
                            <span class="font-bold text-stone-500">عضو غیرفعال</span>
                        @endif
                        <p class="mt-1 flex flex-wrap items-center gap-2 text-xs text-stone-500">
                            <x-ui.badge :tone="$request->status->tone()">{{ $request->status->label() }}</x-ui.badge>
                            <span>{{ $incoming ? 'دریافتی' : 'ارسالی' }} · {{ fa_date($request->created_at, 'j F Y') }}</span>
                            @if ($request->status->value === 'pending')<span>· مهلت تا {{ fa_date($request->expires_at, 'j F') }}</span>@endif
                            @if ($request->mutual)<span>· درخواست دوطرفه</span>@endif
                        </p>
                    </div>
                </div>
                <div class="flex shrink-0 flex-wrap gap-2">
                    @if ($request->status->value === 'pending' && $incoming)
                        <x-ui.button size="sm" icon="check" wire:click="accept({{ $request->id }})" target="accept">پذیرش (۱ اعتبار)</x-ui.button>
                        <x-ui.button size="sm" variant="secondary" wire:click="reject({{ $request->id }})" wire:confirm="درخواست را نمی‌پذیرید؟" target="reject">نمی‌پذیرم</x-ui.button>
                    @elseif ($request->status->value === 'pending')
                        <x-ui.button size="sm" variant="secondary" wire:click="cancel({{ $request->id }})" wire:confirm="درخواست لغو شود؟ اعتبار آن برمی‌گردد." target="cancel">لغو درخواست</x-ui.button>
                    @elseif ($request->status->value === 'accepted')
                        @if ($card)<x-ui.button size="sm" variant="secondary" :href="route('members.show', $card['profile'])">مشاهده پروفایل</x-ui.button>@endif
                        <x-ui.button size="sm" variant="ghost" class="text-red-700" wire:click="withdraw({{ $request->id }})" wire:confirm="آشنایی پایان یابد؟ اعتبار مصرف‌شده برنمی‌گردد." target="withdraw">پایان آشنایی</x-ui.button>
                    @endif
                </div>
            </div>
        @empty
            <x-ui.card>
                <x-ui.empty icon="heart" :title="match ($tab) { 'incoming' => 'درخواست تازه‌ای ندارید', 'outgoing' => 'درخواست بی‌پاسخی ندارید', 'accepted' => 'هنوز آشنایی فعالی ندارید', default => 'موردی نیست' }">
                    @if (in_array($tab, ['outgoing', 'accepted'], true))
                        <x-ui.button :href="route('discover')" variant="secondary">آشنایی با اعضا</x-ui.button>
                    @endif
                </x-ui.empty>
            </x-ui.card>
        @endforelse
        <div>{{ $requests->links() }}</div>
    </div>
</div>
