<div>
    <div class="mb-8">
        <h1 class="text-2xl font-extrabold text-stone-900">ورود به هم‌مانا</h1>
        <p class="mt-2 text-stone-500">خوش برگشتید.</p>
    </div>

    <x-ui.flash class="mb-5"/>

    <form wire:submit="authenticate" class="space-y-5" novalidate>
        <x-ui.input name="login" label="شماره موبایل" ltr type="tel" autocomplete="tel" autofocus/>

        <div class="space-y-1.5">
            <x-ui.input name="password" type="password" label="رمز عبور" ltr autocomplete="current-password"/>
            <div class="text-left">
                <a href="{{ route('password.request') }}" class="text-sm font-semibold text-brand-700 hover:underline">رمز عبور را فراموش کرده‌ام</a>
            </div>
        </div>

        <label class="flex items-center gap-2.5 text-sm text-stone-700">
            <input type="checkbox" wire:model="remember" class="size-4 rounded border-stone-300 text-brand-700 focus:ring-brand-500">
            مرا در این دستگاه به خاطر بسپار
        </label>

        <x-ui.button type="submit" target="authenticate" block size="lg">ورود</x-ui.button>
    </form>

    @if (config('zaryab.google.enabled'))
        <div class="mt-6 flex items-center gap-3 text-xs text-stone-400"><span class="h-px flex-1 bg-stone-200"></span>یا<span class="h-px flex-1 bg-stone-200"></span></div>
        <x-ui.button :href="route('auth.google')" variant="secondary" block class="mt-6">
            <svg class="size-5" viewBox="0 0 48 48" aria-hidden="true"><path fill="#FFC107" d="M43.6 20.5H42V20H24v8h11.3C33.7 32.7 29.2 36 24 36c-6.6 0-12-5.4-12-12s5.4-12 12-12c3.1 0 5.8 1.2 7.9 3l5.7-5.7C34 6.1 29.3 4 24 4 12.9 4 4 12.9 4 24s8.9 20 20 20 20-8.9 20-20c0-1.3-.1-2.4-.4-3.5z"/><path fill="#FF3D00" d="m6.3 14.7 6.6 4.8C14.7 15.1 19 12 24 12c3.1 0 5.8 1.2 7.9 3l5.7-5.7C34 6.1 29.3 4 24 4 16.3 4 9.7 8.3 6.3 14.7z"/><path fill="#4CAF50" d="M24 44c5.2 0 9.9-2 13.4-5.2l-6.2-5.2C29.2 35.1 26.7 36 24 36c-5.2 0-9.6-3.3-11.3-8l-6.5 5C9.5 39.6 16.2 44 24 44z"/><path fill="#1976D2" d="M43.6 20.5H42V20H24v8h11.3c-.8 2.2-2.2 4.2-4.1 5.6l6.2 5.2C37 39.2 44 34 44 24c0-1.3-.1-2.4-.4-3.5z"/></svg>
            ورود با گوگل
        </x-ui.button>
        <p class="mt-2 text-center text-xs text-stone-500">فقط برای حساب‌هایی که گوگل را از صفحه امنیت حساب متصل کرده‌اند.</p>
    @endif

    <p class="mt-8 text-center text-sm text-stone-500">
        هنوز عضو نشده‌اید؟ <a href="{{ route('register') }}" class="font-semibold text-brand-700 hover:underline">ثبت‌نام کنید</a>
    </p>
</div>
