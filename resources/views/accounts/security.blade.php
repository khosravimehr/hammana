<div>
    <x-ui.page-header title="امنیت حساب" description="رمز عبور و دستگاه‌هایی که با آن‌ها وارد حساب شده‌اید."/>

    @if ($notice)
        <x-ui.alert tone="success" class="mb-6">{{ $notice }}</x-ui.alert>
    @endif

    <dl class="mb-6 flex flex-wrap items-center gap-2 rounded-xl border border-stone-200 bg-white px-5 py-4">
        <dt class="text-sm text-stone-600">شماره موبایل ورود</dt>
        <dd class="break-all font-semibold text-stone-900"><bdi dir="ltr">{{ auth()->user()->mobile }}</bdi></dd>
    </dl>

    <div class="grid gap-6 lg:grid-cols-2">
        <x-ui.card title="تغییر رمز عبور" description="پس از تغییر، از همه دستگاه‌های دیگر خارج می‌شوید.">
            <form wire:submit="changePassword" class="space-y-4" novalidate>
                <x-ui.input name="current_password" type="password" label="رمز عبور فعلی" ltr autocomplete="current-password"/>
                <x-ui.input name="password" type="password" label="رمز عبور تازه" ltr autocomplete="new-password" hint="دست‌کم ۸ نویسه، شامل حرف و عدد."/>
                <x-ui.input name="password_confirmation" type="password" label="تکرار رمز عبور تازه" ltr autocomplete="new-password"/>
                <x-ui.button type="submit" target="changePassword">ذخیره رمز تازه</x-ui.button>
            </form>
        </x-ui.card>

        <x-ui.card title="نشست‌های فعال" description="اگر دستگاهی را نمی‌شناسید، از همه دستگاه‌های دیگر خارج شوید و رمز را تغییر دهید.">
            <ul class="divide-y divide-stone-100">
                @foreach ($sessions as $session)
                    <li class="flex items-center gap-3 py-3 first:pt-0">
                        <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-sand-100 text-stone-600"><x-ui.icon name="device"/></span>
                        <div class="min-w-0 flex-1">
                            <p class="font-semibold text-stone-800">{{ $session->agent }}</p>
                            <p class="text-sm text-stone-500">{{ \App\Support\Iran\Jalali::ago($session->last_activity) }} · IP <bdi dir="ltr">{{ $session->ip }}</bdi></p>
                        </div>
                        @if ($session->current)<x-ui.badge tone="success">همین دستگاه</x-ui.badge>@endif
                    </li>
                @endforeach
            </ul>

            @if ($sessions->count() > 1)
                <form wire:submit="logoutOtherSessions" class="mt-5 space-y-3 border-t border-stone-100 pt-5" novalidate>
                    <x-ui.input name="logout_password" type="password" label="رمز عبور برای تأیید" ltr autocomplete="current-password"/>
                    <x-ui.button type="submit" variant="secondary" icon="logout" target="logoutOtherSessions">خروج از دستگاه‌های دیگر</x-ui.button>
                </form>
            @endif
        </x-ui.card>

        @if ($googleEnabled)
            <x-ui.card title="ورود با گوگل" description="پس از اتصال، می‌توانید بدون رمز عبور و با حساب گوگل وارد هم‌مانا شوید." class="lg:col-span-2">
                @if ($google)
                    <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                        <p class="flex items-center gap-2 text-sm text-stone-700"><x-ui.icon name="link" class="size-5 text-brand-600"/>متصل به <bdi dir="ltr" class="font-semibold">{{ $google->maskedEmail() }}</bdi></p>
                        <form method="POST" action="{{ route('auth.google.unlink') }}" class="flex flex-wrap items-end gap-2">
                            @csrf
                            <div class="space-y-1.5">
                                <label for="unlink-password" class="block text-sm font-semibold text-stone-700">رمز عبور برای تأیید</label>
                                <input id="unlink-password" name="password" type="password" dir="ltr" autocomplete="current-password" required class="field">
                            </div>
                            <x-ui.button type="submit" variant="secondary">جدا کردن حساب گوگل</x-ui.button>
                        </form>
                    </div>
                @else
                    <x-ui.button :href="route('auth.google.link')" variant="secondary" icon="link">اتصال حساب گوگل</x-ui.button>
                @endif
            </x-ui.card>
        @endif
    </div>
    @if ($canClose)
        <x-ui.card title="غیرفعال‌سازی یا حذف حساب" class="mt-6" description="هر دو گزینه شما را از همه دستگاه‌ها خارج می‌کند و آشنایی‌ها و درخواست‌های جاری را می‌بندد.">
            <div class="grid gap-4 text-sm leading-7 text-stone-600 md:grid-cols-2">
                <div class="rounded-xl border border-stone-200 p-4">
                    <p class="font-bold text-stone-800">غیرفعال‌سازی موقت</p>
                    <p>پروفایل شما از دید دیگران پنهان می‌شود. هر زمان دوباره وارد شوید، حساب با همه اطلاعات قبلی فعال می‌شود.</p>
                </div>
                <div class="rounded-xl border border-red-200 bg-red-50/40 p-4">
                    <p class="font-bold text-red-800">حذف حساب</p>
                    <p>پس از {{ fa_num($graceDays) }} روز، نام، شماره موبایل، پروفایل، عکس‌ها، پاسخ‌ها و متن پیام‌های شما برای همیشه پاک می‌شود. ورود در این مدت درخواست را لغو می‌کند. سوابق مالی طبق قانون نگه داشته می‌شود.</p>
                </div>
            </div>
            <form wire:submit="closeAccount" class="mt-5 space-y-4" novalidate>
                <fieldset class="flex flex-wrap gap-5 text-sm">
                    <legend class="sr-only">نوع درخواست</legend>
                    <label class="flex items-center gap-2"><input type="radio" wire:model.live="closeMode" value="deactivate" class="size-4 text-brand-700">غیرفعال‌سازی موقت</label>
                    <label class="flex items-center gap-2"><input type="radio" wire:model.live="closeMode" value="delete" class="size-4 text-red-700">حذف حساب</label>
                </fieldset>
                <div class="grid gap-4 md:grid-cols-2">
                    <x-ui.input name="close_reason" label="دلیل (اختیاری؛ به بهبود هم‌مانا کمک می‌کند)" maxlength="300"/>
                    <x-ui.input name="close_password" type="password" label="رمز عبور برای تأیید" ltr autocomplete="current-password"/>
                </div>
                @if ($closeMode === 'delete')
                    <label class="flex items-start gap-2.5 text-sm text-stone-700">
                        <input type="checkbox" wire:model="close_confirm" class="mt-1 size-4 rounded border-stone-300 text-red-700">
                        می‌دانم که پس از پایان مهلت، اطلاعات من قابل بازگرداندن نیست.
                    </label>
                    @error('close_confirm')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
                @endif
                <x-ui.button type="submit" :variant="$closeMode === 'delete' ? 'danger' : 'secondary'" target="closeAccount">
                    {{ $closeMode === 'delete' ? 'ثبت درخواست حذف حساب' : 'غیرفعال کردن حساب' }}
                </x-ui.button>
            </form>
        </x-ui.card>
    @endif
</div>

