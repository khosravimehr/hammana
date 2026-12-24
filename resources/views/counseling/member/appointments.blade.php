<div>
    <x-ui.page-header title="نوبت‌ها و پرونده‌های مشاوره من" :description="'نوبت تأییدشده را تا '.fa_num($cancelHours).' ساعت پیش از جلسه می‌توانید لغو کنید.'">
        <x-ui.button :href="route('counseling')" icon="search">رزرو نوبت تازه</x-ui.button>
    </x-ui.page-header>
    <x-ui.flash class="mb-4"/>
    @if ($notice)<x-ui.alert tone="info" class="mb-4">{{ $notice }}</x-ui.alert>@endif

    <h2 class="mb-3 font-bold text-stone-800">نوبت‌های پیش رو</h2>
    <div class="mb-8 space-y-4">
        @forelse ($upcoming as $a)
            <x-ui.card wire:key="my-{{ $a->id }}">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0">
                        <p class="font-bold text-stone-900">{{ $a->when() }}</p>
                        <p class="text-sm text-stone-600">{{ $a->counselor->displayName() }} · {{ $a->center->name }} · {{ $a->method->label() }}</p>
                        @if ($a->contactWindowOpen())
                            <div class="mt-2 text-sm leading-7">
                                @if ($a->contact_shared_at)
                                    <p>شماره تماس شما <bdi dir="ltr">{{ auth()->user()->mobile }}</bdi> برای هماهنگی این نوبت با مدیر مرکز به اشتراک گذاشته شده است.</p>
                                    <button type="button" class="font-semibold text-red-700 underline" wire:click="setContactSharing({{ $a->id }}, false)">توقف نمایش شماره تماس</button>
                                @else
                                    <button type="button" class="font-semibold text-brand-700 underline" wire:confirm="شماره موبایل شما برای هماهنگی این نوبت در اختیار مدیر مرکز قرار بگیرد؟" wire:click="setContactSharing({{ $a->id }}, true)">اشتراک شماره تماس با مدیر مرکز</button>
                                @endif
                            </div>
                        @endif
                        @if ($a->method->value === 'in_person' && $a->location_text)
                            <p class="mt-1 flex gap-1.5 text-sm text-stone-600"><x-ui.icon name="map-pin" class="mt-0.5 size-4 shrink-0"/>{{ $a->location_text }}</p>
                        @endif
                        @if ($service->canSeeMeeting(auth()->user(), $a) && $a->meeting_link)
                            <p class="mt-2 text-sm"><a href="{{ $a->meeting_link }}" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1.5 font-semibold text-brand-700 hover:underline"><x-ui.icon name="link" class="size-4"/>ورود به جلسه آنلاین</a></p>
                        @elseif ($a->method->value === 'online')
                            <p class="mt-1 text-xs text-stone-500">پیوند جلسه پس از تأیید مرکز اینجا نمایش داده می‌شود.</p>
                        @endif
                    </div>
                    <x-ui.badge :tone="$a->status->tone()">{{ $a->status->label() }}</x-ui.badge>
                </div>
                @if ($service->memberMayCancel($a))
                    <button type="button" wire:click="askCancel({{ $a->id }})" class="mt-3 text-sm font-semibold text-red-700 hover:underline">لغو نوبت</button>
                @endif
            </x-ui.card>
        @empty
            <x-ui.card><x-ui.empty icon="clock" title="نوبت فعالی ندارید" text="از بخش مشاوره، مرکز و مشاور مناسب را انتخاب کنید."/></x-ui.card>
        @endforelse
    </div>

    @if ($past->isNotEmpty())
        <h2 class="mb-3 font-bold text-stone-800">سابقه نوبت‌ها</h2>
        <x-ui.card padding="p-0" class="mb-8">
            @foreach ($past as $a)
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-stone-100 px-5 py-3 last:border-0" wire:key="past-{{ $a->id }}">
                    <div class="min-w-0 text-sm">
                        <p class="font-semibold text-stone-800">{{ $a->when() }}</p>
                        <p class="text-stone-500">{{ $a->counselor->displayName() }} · {{ $a->center->name }}@if ($a->cancel_reason && in_array($a->status->value, ['cancelled', 'rejected'], true)) · {{ $a->cancel_reason }}@endif</p>
                    </div>
                    <x-ui.badge :tone="$a->status->tone()">{{ $a->status->label() }}</x-ui.badge>
                </div>
            @endforeach
        </x-ui.card>
    @endif

    @if ($cases->isNotEmpty())
        <h2 class="mb-3 font-bold text-stone-800">اشتراک اطلاعات و پرونده‌ها</h2>
        <div class="space-y-4">
            @foreach ($cases as $case)
                <x-ui.card wire:key="case-{{ $case->id }}">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <p class="font-bold text-stone-900">{{ $case->center->name }} <span class="text-sm font-normal text-stone-500">· {{ $case->topic->label() }}</span></p>
                            <p class="mt-1 text-sm text-stone-600">مشاور: {{ $case->counselor?->displayName() ?? 'هنوز تعیین نشده' }}</p>
                            @if ($case->status_note && in_array($case->status->value, ['declined', 'completed', 'cancelled'], true))<p class="mt-1 text-xs text-stone-500">{{ $case->status_note }}</p>@endif
                        </div>
                        <x-ui.badge :tone="$case->status->tone()">{{ $case->status->label() }}</x-ui.badge>
                    </div>
                    @if ($case->status->value === 'awaiting_consent')
                        <div class="mt-4 rounded-xl bg-gold-50 p-4">
                            <p class="text-sm font-semibold text-gold-900">برای شروع، رضایت خود را ثبت کنید. چه اطلاعاتی با این مرکز به اشتراک گذاشته شود؟</p>
                            <div class="mt-2 space-y-1">
                                @foreach ($scopes as $key => $label)
                                    <label class="flex items-start gap-2 text-sm"><input type="checkbox" wire:model="consentScope.{{ $case->id }}" value="{{ $key }}" class="mt-1 size-4 rounded border-stone-300 text-brand-700">{{ $label }}</label>
                                @endforeach
                            </div>
                            <div class="mt-3 flex gap-2">
                                <x-ui.button size="sm" wire:click="giveConsent({{ $case->id }})" target="giveConsent">ثبت رضایت</x-ui.button>
                                <x-ui.button size="sm" variant="ghost" wire:click="revoke({{ $case->id }})">نمی‌خواهم</x-ui.button>
                            </div>
                        </div>
                    @elseif ($case->activeConsent)
                        <div class="mt-4 flex flex-wrap items-center justify-between gap-3 border-t border-stone-100 pt-3 text-xs text-stone-600">
                            <p><x-ui.icon name="eye" class="inline size-4"/> دسترسی فعال: {{ $case->center->name }}{{ $case->counselor ? ' و '.$case->counselor->displayName() : '' }} — {{ collect($case->activeConsent->scope)->map(fn ($s) => explode(' (', $scopes[$s] ?? $s)[0])->join('، ') }}</p>
                            <button type="button" wire:click="revoke({{ $case->id }})" wire:confirm="دسترسی مرکز به اطلاعات شما لغو و پرونده بسته شود؟" class="font-semibold text-red-700 hover:underline">لغو رضایت</button>
                        </div>
                    @endif
                </x-ui.card>
            @endforeach
        </div>
    @endif

    <x-ui.modal model="showCancel" title="لغو نوبت">
        <form id="cancel-form" wire:submit="cancel" novalidate>
            <x-ui.textarea name="reason" label="دلیل (اختیاری)" rows="2" maxlength="500"/>
        </form>
        <x-slot:footer>
            <x-ui.button variant="secondary" x-on:click="open = false">انصراف</x-ui.button>
            <x-ui.button type="submit" form="cancel-form" variant="danger" target="cancel">لغو نوبت</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>
</div>
