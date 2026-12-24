<div>
    <div class="mb-8">
        <h1 class="text-2xl font-extrabold text-stone-900">بازیابی رمز عبور</h1>
        <p class="mt-2 leading-7 text-stone-500">کد بازیابی به شماره موبایل حساب شما پیامک می‌شود.</p>
    </div>

    <x-ui.steps :steps="['شماره موبایل', 'رمز تازه']" :current="$step" class="mb-8"/>

    <x-ui.flash class="mb-5"/>

    @if ($step === 1)
        <form wire:submit="sendCode" class="space-y-5" novalidate>
            <x-ui.input name="mobile" label="شماره موبایل" type="tel" ltr inputmode="tel" autocomplete="tel" placeholder="۰۹۱۲۳۴۵۶۷۸۹" autofocus/>
            <x-ui.button type="submit" target="sendCode" block size="lg">ارسال کد بازیابی</x-ui.button>
        </form>
    @else
        <form wire:submit="resetPassword" class="space-y-5" novalidate>
            <x-ui.alert tone="info">
                اگر شماره <span dir="ltr" class="font-bold">{{ \App\Support\Iran\Mobile::format($mobile) }}</span> در هم‌مانا حساب داشته باشد، کد بازیابی برای آن پیامک شد.
                <button type="button" wire:click="changeMobile" class="font-semibold text-brand-700 hover:underline">ویرایش شماره</button>
            </x-ui.alert>

            <x-ui.input name="code" label="کد بازیابی" ltr inputmode="numeric" autocomplete="one-time-code" maxlength="12" autofocus
                class="[&_input]:text-center [&_input]:text-2xl [&_input]:tracking-[0.5em]"/>
            <x-ui.input name="password" type="password" label="رمز عبور تازه" ltr autocomplete="new-password" hint="دست‌کم ۸ نویسه، شامل حرف و عدد."/>
            <x-ui.input name="password_confirmation" type="password" label="تکرار رمز عبور تازه" ltr autocomplete="new-password"/>

            <x-ui.button type="submit" target="resetPassword" block size="lg">ذخیره رمز تازه</x-ui.button>

            <div x-data="countdown({{ $resendIn }})" x-init="$watch('$wire.resendIn', v => start(v))" class="text-center text-sm text-stone-500">
                <span x-show="left > 0">ارسال دوباره کد تا <span x-text="label" class="font-semibold tabular-nums"></span> دیگر</span>
                <button type="button" x-show="left === 0" x-cloak wire:click="resend" wire:loading.attr="disabled" class="font-semibold text-brand-700 hover:underline">ارسال دوباره کد</button>
            </div>
        </form>
    @endif

    <p class="mt-8 text-center text-sm text-stone-500">
        <a href="{{ route('login') }}" class="font-semibold text-brand-700 hover:underline">بازگشت به ورود</a>
    </p>
</div>
