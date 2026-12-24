<div>
    <a href="{{ route('counselor.index') }}" class="mb-4 inline-flex items-center gap-1 text-sm font-semibold text-brand-700 hover:underline"><x-ui.icon name="arrow-left" class="size-4 rotate-180"/>همه پرونده‌ها</a>
    <x-ui.page-header :title="'پرونده #'.fa_num($case->id).' · '.$case->member->first_name" :description="$case->topic->label().' · '.$case->center->name">
        <x-ui.badge :tone="$case->status->tone()" class="text-sm">{{ $case->status->label() }}</x-ui.badge>
    </x-ui.page-header>

    @if ($notice)
        <x-ui.alert :tone="$noticeTone" class="mb-6">{{ $notice }}</x-ui.alert>
    @endif

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6">
            <x-ui.card title="اطلاعات به اشتراک گذاشته‌شده" description="فقط با رضایت عضو و تا زمانی که رضایت فعال است.">
                @if ($profile)
                    <dl class="space-y-2 text-sm">
                        <div class="flex justify-between"><dt class="text-stone-500">سن</dt><dd>{{ fa_num($profile->age()) }}</dd></div>
                        <div class="flex justify-between"><dt class="text-stone-500">شهر</dt><dd>{{ $profile->city?->name }}</dd></div>
                        <div class="flex justify-between"><dt class="text-stone-500">تحصیلات</dt><dd>{{ $profile->education?->label() }}</dd></div>
                        <div class="flex justify-between"><dt class="text-stone-500">شغل</dt><dd>{{ $profile->occupation }}</dd></div>
                        <div class="flex justify-between"><dt class="text-stone-500">وضعیت تأهل</dt><dd>{{ $profile->marital_status?->label() }}</dd></div>
                    </dl>
                    @if ($profile->bio)<p class="mt-3 border-t border-stone-100 pt-3 text-sm leading-7 text-stone-700">{{ $profile->bio }}</p>@endif
                @else
                    <p class="text-sm text-stone-500">اطلاعات پروفایل به اشتراک گذاشته نشده است.</p>
                @endif
                @if ($case->member_note)
                    <p class="mt-3 rounded-xl bg-sand-100 p-3 text-sm leading-7 text-stone-700">{{ $case->member_note }}</p>
                @endif
            </x-ui.card>
            @if ($answers !== null)
                <x-ui.card title="پاسخ‌های پرسشنامه">
                    @forelse ($answers as [$q, $a])
                        <div class="border-b border-stone-100 py-2 text-sm last:border-0"><p class="text-stone-500">{{ $q }}</p><p class="font-semibold">{{ $a }}</p></div>
                    @empty
                        <p class="text-sm text-stone-500">پاسخی ثبت نشده است.</p>
                    @endforelse
                </x-ui.card>
            @endif
        </div>

        <div class="space-y-6 lg:col-span-2">
            @if ($case->status->value === 'requested' && $manager)
                <x-ui.card title="بررسی درخواست">
                    <div class="grid gap-4 sm:grid-cols-[1fr_auto] sm:items-end">
                        <x-ui.select name="assignTo" label="سپردن به مشاور" :options="$counselors->mapWithKeys(fn ($c) => [$c->id => $c->displayName()])->all()"/>
                        <x-ui.button wire:click="accept" target="accept">پذیرش پرونده</x-ui.button>
                    </div>
                    <div class="mt-4 grid gap-3 border-t border-stone-100 pt-4 sm:grid-cols-[1fr_auto] sm:items-end">
                        <x-ui.input name="declineReason" label="یا رد درخواست با ذکر دلیل"/>
                        <x-ui.button variant="secondary" wire:click="decline" target="decline">رد درخواست</x-ui.button>
                    </div>
                </x-ui.card>
            @endif

            @if (in_array($case->status->value, ['accepted', 'in_progress'], true))
                <x-ui.card title="جلسه مشاوره">
                    @foreach ($case->appointments->filter(fn ($a) => $a->status->isActive()) as $a)
                        <p class="mb-2 text-sm text-brand-800" wire:key="ca-{{ $a->id }}">نوبت: {{ $a->when() }} ({{ $a->method->label() }}) · {{ $a->status->label() }}</p>
                    @endforeach
                    @if ($methods === [])
                        <p class="text-sm text-stone-500">برای تعیین وقت، روش مشاوره و ساعات کاری مشاور باید تنظیم شده باشد.</p>
                    @else
                        <div class="mb-3 flex flex-wrap gap-2">
                            @foreach ($methods as $m)
                                <button type="button" wire:click="$set('mode', '{{ $m->value }}')" class="rounded-full px-3 py-1 text-sm font-semibold {{ $mode === $m->value ? 'bg-brand-700 text-white' : 'bg-stone-100 text-stone-600' }}">{{ $m->label() }}</button>
                            @endforeach
                        </div>
                        @forelse ($slots as $date => $daySlots)
                            <div class="mb-2" wire:key="cs-{{ $date }}">
                                <p class="text-sm font-semibold text-stone-700">{{ fa_date(\Carbon\CarbonImmutable::parse($date), 'l j F') }}</p>
                                <div class="mt-1 flex flex-wrap gap-1.5">
                                    @foreach ($daySlots as $s)
                                        <button type="button" wire:click="scheduleAt('{{ $s->toDateTimeString() }}')" wire:confirm="جلسه در {{ fa_date($s, 'l j F') }} ساعت {{ fa_num($s->format('H:i')) }} ثبت شود؟" class="rounded-lg border border-brand-200 px-2.5 py-1 text-sm text-brand-800 hover:bg-brand-50" dir="ltr">{{ fa_num($s->format('H:i')) }}</button>
                                    @endforeach
                                </div>
                            </div>
                        @empty
                            <p class="text-sm text-stone-500">زمان آزادی در روزهای پیش رو نیست.</p>
                        @endforelse
                    @endif
                    <div class="mt-4 grid gap-3 border-t border-stone-100 pt-4 sm:grid-cols-[1fr_auto] sm:items-end">
                        <x-ui.input name="completionNote" label="جمع‌بندی برای عضو (اختیاری)"/>
                        <x-ui.button variant="secondary" wire:click="complete" wire:confirm="پرونده پایان یابد؟" target="complete">پایان مشاوره</x-ui.button>
                    </div>
                </x-ui.card>
            @endif

            <x-ui.card title="یادداشت‌های مشاور" description="رمزنگاری‌شده؛ فقط مشاوران دارای دسترسی به این پرونده می‌بینند. یادداشت‌ها ویرایش یا حذف نمی‌شوند.">
                @forelse ($case->notes as $n)
                    <div class="border-b border-stone-100 py-3 last:border-0">
                        <p class="whitespace-pre-line text-sm leading-7 text-stone-800">{{ $n->body }}</p>
                        <p class="mt-1 text-xs text-stone-500">{{ $n->author->fullName() }} · {{ \App\Support\Iran\Jalali::dateTime($n->created_at) }}</p>
                    </div>
                @empty
                    <p class="text-sm text-stone-500">هنوز یادداشتی ثبت نشده است.</p>
                @endforelse
                <form wire:submit="addNote" class="mt-4 space-y-3 border-t border-stone-100 pt-4" novalidate>
                    <x-ui.textarea name="note" label="یادداشت تازه" rows="3" maxlength="5000"/>
                    <x-ui.button type="submit" size="sm" target="addNote">افزودن یادداشت</x-ui.button>
                </form>
            </x-ui.card>
        </div>
    </div>
</div>
