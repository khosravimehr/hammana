<div>
    <x-ui.page-header title="نوبت‌های مشاوره" :description="$center->name">
        <x-ui.button variant="secondary" size="sm" :href="route('center.holidays')" icon="clock">تعطیلات مرکز</x-ui.button>
    </x-ui.page-header>
    @if ($notice)<x-ui.alert tone="info" class="mb-4">{{ $notice }}</x-ui.alert>@endif

    <div class="mb-4 flex flex-wrap items-end justify-between gap-4">
        <nav class="flex flex-wrap gap-2" aria-label="بخش‌های نوبت">
            @foreach (['requests' => 'درخواست‌های تازه', 'upcoming' => 'تأییدشده‌های پیش رو', 'calendar' => 'تقویم هفتگی', 'past' => 'گذشته و لغوشده'] as $key => $label)
                <button type="button" wire:click="$set('tab', '{{ $key }}')" @if ($tab === $key) aria-current="page" @endif
                    class="rounded-full px-4 py-2 text-sm font-semibold {{ $tab === $key ? 'bg-brand-700 text-white' : 'bg-white text-stone-600 ring-1 ring-stone-200 hover:bg-stone-50' }}">
                    {{ $label }}@if ($key === 'requests' && $pendingCount)<span class="ms-1 rounded-full bg-gold-400 px-1.5 text-xs text-stone-900">{{ fa_num($pendingCount) }}</span>@endif
                </button>
            @endforeach
        </nav>
        <div class="w-56"><x-ui.select name="counselor" label="مشاور" :options="$counselors" placeholder="همه مشاوران" live/></div>
    </div>

    @if ($tab === 'calendar')
        <x-ui.card>
            <div class="mb-4 flex items-center justify-between gap-2">
                <x-ui.button size="sm" variant="secondary" wire:click="$set('week', {{ $week - 1 }})">هفته قبل</x-ui.button>
                <p class="font-semibold text-stone-800">{{ fa_date($weekStart, 'j F') }} تا {{ fa_date($weekStart->addDays(6), 'j F Y') }}</p>
                <x-ui.button size="sm" variant="secondary" wire:click="$set('week', {{ $week + 1 }})">هفته بعد</x-ui.button>
            </div>
            <div class="grid gap-3 md:grid-cols-7">
                @for ($d = 0; $d < 7; $d++)
                    @php $day = $weekStart->addDays($d); $items = $calendar[$day->toDateString()] ?? collect(); @endphp
                    <div class="min-w-0 rounded-xl border {{ $day->isToday() ? 'border-brand-400 bg-brand-50/40' : 'border-stone-200' }} p-2" wire:key="cal-{{ $day->toDateString() }}">
                        <p class="mb-2 text-center text-sm font-bold text-stone-700">{{ fa_date($day, 'l') }}<span class="block text-xs font-normal text-stone-500">{{ fa_date($day, 'j F') }}</span></p>
                        @forelse ($items as $a)
                            <div class="mb-1.5 rounded-lg px-2 py-1 text-xs leading-5 {{ $a->status->value === 'pending' ? 'bg-gold-50 text-gold-900' : ($a->status->value === 'confirmed' ? 'bg-emerald-50 text-emerald-900' : 'bg-stone-100 text-stone-600') }}">
                                <span class="font-bold" dir="ltr">{{ fa_num($a->starts_at->format('H:i')) }}</span> {{ $a->counselor->fullName() }}<span class="block">{{ $a->method->label() }} · {{ $a->status->label() }}</span>
                            </div>
                        @empty
                            <p class="text-center text-xs text-stone-400">—</p>
                        @endforelse
                    </div>
                @endfor
            </div>
        </x-ui.card>
    @else
        <x-ui.card padding="p-0">
            @forelse ($appointments as $a)
                <div class="border-b border-stone-100 px-5 py-4 last:border-0" wire:key="ap-{{ $a->id }}">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="font-bold text-stone-900">{{ $a->when() }}</p>
                            <p class="text-sm text-stone-600">{{ $a->counselor->displayName() }} · {{ $a->method->label() }} · مراجع: {{ $a->member->fullName() }}</p>
                            @if ($appointmentService->canSeeContact(auth()->user(), $a))
                                <p class="mt-1 text-sm">شماره تماس مراجع:
                                    <a class="inline-block font-semibold text-brand-700 underline" href="tel:{{ $a->member->mobile }}" dir="ltr">{{ $a->member->mobile }}</a>
                                </p>
                            @endif
                            @if ($a->topic)<p class="text-sm text-stone-500">موضوع: {{ $a->topic->label() }}</p>@endif
                            @if ($a->member_note)<p class="mt-1 text-sm leading-7 text-stone-600">«{{ $a->member_note }}»</p>@endif
                            @if ($a->cancel_reason && in_array($a->status->value, ['cancelled', 'rejected'], true))<p class="mt-1 text-xs text-stone-500">دلیل: {{ $a->cancel_reason }}</p>@endif
                            @if ($a->counseling_case_id)<p class="mt-1 text-xs text-brand-700">عضو اطلاعات پروفایل خود را با مرکز به اشتراک گذاشته است.</p>@endif
                        </div>
                        <x-ui.badge :tone="$a->status->tone()">{{ $a->status->label() }}</x-ui.badge>
                    </div>
                    <div class="mt-3 flex flex-wrap gap-2">
                        @if ($a->status->value === 'pending')
                            <x-ui.button size="sm" wire:click="confirm({{ $a->id }})" target="confirm" icon="check">تأیید</x-ui.button>
                            <x-ui.button size="sm" variant="secondary" wire:click="openMove({{ $a->id }})">پیشنهاد زمان دیگر</x-ui.button>
                            <x-ui.button size="sm" variant="ghost" class="text-red-700" wire:click="ask({{ $a->id }}, 'reject')">رد</x-ui.button>
                        @elseif ($a->status->value === 'confirmed')
                            @if ($a->starts_at->isPast())
                                <x-ui.button size="sm" wire:click="complete({{ $a->id }})" target="complete">برگزار شد</x-ui.button>
                                <x-ui.button size="sm" variant="secondary" wire:click="noShow({{ $a->id }})" wire:confirm="عدم حضور عضو ثبت شود؟">عضو حاضر نشد</x-ui.button>
                            @else
                                <x-ui.button size="sm" variant="secondary" wire:click="openMove({{ $a->id }})">تغییر زمان</x-ui.button>
                                <x-ui.button size="sm" variant="ghost" class="text-red-700" wire:click="ask({{ $a->id }}, 'cancel')">لغو نوبت</x-ui.button>
                            @endif
                        @endif
                    </div>
                </div>
            @empty
                <div class="p-5"><x-ui.empty icon="clock" title="موردی نیست"/></div>
            @endforelse
        </x-ui.card>
        @if ($appointments?->hasPages())<div class="mt-4">{{ $appointments->links() }}</div>@endif
    @endif

    <x-ui.modal model="showReason" :title="$action === 'reject' ? 'رد درخواست نوبت' : 'لغو نوبت'">
        <form id="reason-form" wire:submit="decide" novalidate>
            <x-ui.textarea name="reason" label="دلیل (به عضو نمایش داده می‌شود)" rows="3" maxlength="500"/>
        </form>
        <x-slot:footer>
            <x-ui.button variant="secondary" x-on:click="open = false">انصراف</x-ui.button>
            <x-ui.button type="submit" form="reason-form" variant="danger" target="decide">{{ $action === 'reject' ? 'رد درخواست' : 'لغو نوبت' }}</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>

    <x-ui.modal model="showMove" title="انتخاب زمان تازه" max-width="max-w-2xl">
        @if ($moving)
            <p class="mb-4 text-sm text-stone-600">{{ $moving->counselor->displayName() }} · {{ $moving->method->label() }} · زمان فعلی: {{ $moving->when() }}</p>
            @forelse ($moveSlots as $date => $slots)
                <div class="mb-3" wire:key="mv-{{ $date }}">
                    <p class="text-sm font-semibold text-stone-800">{{ fa_date(\Carbon\CarbonImmutable::parse($date), 'l j F') }}</p>
                    <div class="mt-1 flex flex-wrap gap-1.5">
                        @foreach ($slots as $s)
                            <button type="button" wire:click="move('{{ $s->toDateTimeString() }}')" wire:confirm="نوبت به {{ fa_date($s, 'l j F') }} ساعت {{ fa_num($s->format('H:i')) }} منتقل شود؟"
                                class="rounded-lg border border-brand-200 px-2.5 py-1 text-sm text-brand-800 hover:bg-brand-50" dir="ltr">{{ fa_num($s->format('H:i')) }}</button>
                        @endforeach
                    </div>
                </div>
            @empty
                <p class="text-sm text-stone-500">زمان آزاد دیگری برای این مشاور نیست.</p>
            @endforelse
        @endif
        <x-slot:footer>
            <x-ui.button variant="secondary" x-on:click="open = false">بستن</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>
</div>
