<div>
    @if (! $invitation)
        <x-ui.alert tone="warning" title="این دعوت معتبر نیست">ممکن است قبلاً پذیرفته یا لغو شده باشد.</x-ui.alert>
    @else
        <div class="mb-6">
            <h1 class="text-2xl font-extrabold text-stone-900">دعوت به همراهی خانواده</h1>
            <p class="mt-2 leading-7 text-stone-600">{{ $invitation->member->first_name }} شما را دعوت کرده است تا بخش‌هایی از پروفایل او در هم‌مانا را ببینید. این دسترسی فقط برای دیدن است و هر زمان قابل لغو است.</p>
        </div>

        @auth
            <x-ui.button block size="lg" wire:click="acceptAsCurrentUser" target="acceptAsCurrentUser">پذیرش دعوت با حساب فعلی</x-ui.button>
            @error('mobile')<p class="mt-3 text-sm text-red-600">{{ $message }}</p>@enderror
        @else
            @if ($step === 1)
                <form wire:submit="sendCode" class="space-y-4" novalidate>
                    <x-ui.input name="mobile" label="شماره موبایلی که دعوت به آن ارسال شده" type="tel" ltr inputmode="tel" autofocus/>
                    <x-ui.button type="submit" block size="lg" target="sendCode">دریافت کد تأیید</x-ui.button>
                </form>
            @elseif ($step === 2)
                <form wire:submit="verifyCode" class="space-y-4" novalidate>
                    <x-ui.input name="code" label="کد تأیید" ltr inputmode="numeric" autocomplete="one-time-code" autofocus/>
                    <x-ui.button type="submit" block size="lg" target="verifyCode">تأیید</x-ui.button>
                </form>
            @elseif ($step === 3)
                <form wire:submit="createAccount" class="space-y-4" novalidate>
                    <p class="text-sm leading-7 text-stone-600">برای ورودهای بعدی یک رمز عبور انتخاب کنید. با همین شماره موبایل وارد می‌شوید.</p>
                    <x-ui.input name="password" type="password" label="رمز عبور" ltr autocomplete="new-password" hint="دست‌کم ۸ نویسه، شامل حرف و عدد."/>
                    <x-ui.input name="password_confirmation" type="password" label="تکرار رمز عبور" ltr autocomplete="new-password"/>
                    <x-ui.button type="submit" block size="lg" target="createAccount">ساخت حساب و پذیرش دعوت</x-ui.button>
                </form>
            @else
                <x-ui.alert tone="info" title="این شماره در هم‌مانا حساب دارد">با همان حساب وارد شوید؛ پس از ورود به این صفحه برمی‌گردید و دعوت را می‌پذیرید.</x-ui.alert>
                <x-ui.button :href="route('login')" block class="mt-4">ورود</x-ui.button>
            @endif
        @endauth
    @endif
</div>
