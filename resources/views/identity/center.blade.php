<div @if ($polling) wire:poll.3s @endif>
    <x-ui.page-header title="احراز هویت" description="برای ارسال درخواست آشنایی، هر دو مرحله باید تأیید شود. مشاهده و جست‌وجوی پروفایل‌ها پیش از آن هم ممکن است."/>

    @if ($notice)
        <x-ui.alert :tone="$noticeTone" class="mb-6">{{ $notice }}</x-ui.alert>
    @endif

    <div class="grid gap-6 lg:grid-cols-3">
        <x-ui.card title="اطلاعات هویتی" class="lg:col-span-1">
            <dl class="space-y-3 text-sm">
                <div class="flex justify-between gap-3"><dt class="text-stone-500">نام و نام خانوادگی</dt><dd class="font-semibold">{{ $user->fullName() }}</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-stone-500">تاریخ تولد</dt><dd class="font-semibold">{{ $profile->birth_date ? fa_date($profile->birth_date) : '—' }}</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-stone-500">کد ملی</dt><dd dir="ltr" class="font-semibold">{{ $profile->national_id ? fa_num($profile->maskedNationalId()) : '—' }}</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-stone-500">موبایل</dt><dd dir="ltr" class="font-semibold">{{ mask_mobile($user->mobile) }}</dd></div>
            </dl>

            @if (! $profile->birth_date)
                <x-ui.alert tone="warning" class="mt-5">ابتدا تاریخ تولد را در <a href="{{ route('profile.edit', ['step' => 1]) }}" class="font-semibold underline">پروفایل</a> ثبت کنید.</x-ui.alert>
            @endif

            @if ($locked)
                <p class="mt-5 flex items-start gap-2 text-sm leading-7 text-stone-500"><x-ui.icon name="lock" class="mt-1 size-4 shrink-0"/>اطلاعات هویتی پس از تأیید قفل شده است.</p>
            @else
                <form wire:submit="saveNationalId" class="mt-5 space-y-3 border-t border-stone-100 pt-5" novalidate>
                    <x-ui.input name="nationalId" :label="$profile->national_id ? 'تغییر کد ملی' : 'کد ملی'" ltr inputmode="numeric" maxlength="12" autocomplete="off" placeholder="۰۰۱۲۳۴۵۶۷۸"/>
                    <x-ui.button type="submit" size="sm" target="saveNationalId">ذخیره کد ملی</x-ui.button>
                </form>
            @endif
            <p class="mt-4 text-xs leading-6 text-stone-500">کد ملی رمزنگاری‌شده نگهداری می‌شود و به هیچ عضوی نمایش داده نمی‌شود. هم‌مانا فقط نتیجه تطبیق را نگه می‌دارد، نه اطلاعات ثبت احوال را.</p>
        </x-ui.card>

        <div class="space-y-6 lg:col-span-2">
            @foreach ($states as $key => $state)
                @php
                    $service = $state->service;
                    $status = $state->status;
                    $canStart = $key === 'A'
                        ? ($profile->national_id && $profile->birth_date)
                        : $states['A']->isVerified();
                @endphp
                <x-ui.card :title="($key === 'A' ? 'مرحله ۱: ' : 'مرحله ۲: ').$service->label()" :description="$service->description()" wire:key="svc-{{ $key }}">
                    <x-slot:actions><x-ui.badge :tone="$status->tone()">{{ $state->awaitingReview() ? 'در انتظار بررسی مدیر' : $status->label() }}</x-ui.badge></x-slot:actions>

                    @switch($status->value)
                        @case('verified')
                            <p class="flex items-center gap-2 text-sm text-emerald-700"><x-ui.icon name="check-circle"/>تأییدشده در {{ fa_date($state->verified_at) }}</p>
                            @break
                        @case('pending')
                            @if ($state->awaitingReview())
                                <p role="status" class="text-sm leading-7 text-stone-700">درخواست شما ثبت شده و در حال بررسی است. پس از بررسی مدیر، نتیجه در همین صفحه و بخش اعلان‌ها نمایش داده می‌شود.</p>
                                <x-ui.button size="sm" variant="secondary" wire:click="$refresh">به‌روزرسانی وضعیت</x-ui.button>
                                @break
                            @endif
                            <p class="flex items-center gap-2 text-sm text-stone-600">
                                <svg class="size-4 animate-spin text-brand-600" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-opacity=".25" stroke-width="3"/><path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="3" stroke-linecap="round"/></svg>
                                در حال استعلام از سرویس… نتیجه همین‌جا نمایش داده می‌شود.
                            </p>
                            @break
                        @case('failed')
                            <x-ui.alert tone="danger">
                                @if ($state->result_code === 'admin_rejected')
                                    مدیر این مرحله را تأیید نکرد. اطلاعات خود را بررسی کنید و در صورت نیاز با پشتیبانی تماس بگیرید.
                                @elseif ($key === 'A')
                                    اطلاعات واردشده (کد ملی، تاریخ تولد یا نام و نام خانوادگی) با اطلاعات ثبت احوال مطابقت ندارد. اطلاعات را بررسی و در صورت نیاز اصلاح کنید و دوباره تلاش کنید.
                                @else
                                    این شماره موبایل به نام صاحب این کد ملی ثبت نشده است. سیم‌کارت باید به نام خودتان باشد؛ در غیر این صورت با پشتیبانی تماس بگیرید.
                                @endif
                            </x-ui.alert>
                            @break
                        @case('error')
                            <x-ui.alert tone="warning">
                                سرویس استعلام موقتاً پاسخ نداد. این به معنی رد شدن نیست.
                                @if ($state->next_retry_at) به‌طور خودکار حدود ساعت {{ fa_date($state->next_retry_at, 'H:i') }} دوباره تلاش می‌کنیم. @endif
                            </x-ui.alert>
                            @break
                        @default
                            <p class="text-sm text-stone-500">{{ $canStart ? 'آماده استعلام.' : ($key === 'A' ? 'برای شروع، کد ملی و تاریخ تولد لازم است.' : 'پس از تأیید مرحله ۱ فعال می‌شود.') }}</p>
                    @endswitch

                    @if (in_array($status->value, ['unverified', 'failed', 'error'], true) && $canStart)
                        <div class="mt-4 flex flex-wrap items-center gap-3">
                            <x-ui.button size="sm" wire:click="start('{{ $key }}')" target="start" :disabled="$attemptsLeft[$key] === 0" icon="{{ $status->value === 'unverified' ? 'shield' : 'refresh' }}">
                                {{ ! $directLookup ? 'درخواست بررسی مدیر' : ($status->value === 'unverified' ? 'شروع استعلام' : 'تلاش دوباره') }}
                            </x-ui.button>
                            <span class="text-xs text-stone-500">{{ fa_num($attemptsLeft[$key]) }} تلاش دیگر در ۲۴ ساعت</span>
                        </div>
                    @endif
                </x-ui.card>
            @endforeach
        </div>
    </div>
</div>
