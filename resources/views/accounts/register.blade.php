<div>
    <div class="mb-8">
        @if ($center)
            <h1 class="text-2xl font-extrabold text-stone-900">ثبت‌نام مرکز مشاوره در هم‌مانا</h1>
            <p class="mt-2 leading-7 text-stone-500">این حساب برای نماینده یا مدیر مرکز است. پس از ساخت حساب، اطلاعات و مدارک مرکز را مرحله‌به‌مرحله وارد و برای بررسی ارسال می‌کنید؛ می‌توانید هر زمان ذخیره کنید و بعداً ادامه دهید.</p>
        @else
            <h1 class="text-2xl font-extrabold text-stone-900">ساخت حساب در هم‌مانا</h1>
            <p class="mt-2 leading-7 text-stone-500">ثبت‌نام چند دقیقه بیشتر طول نمی‌کشد. تکمیل پروفایل را می‌توانید بعداً و با فرصت انجام دهید.</p>
        @endif
    </div>

    <x-ui.steps :steps="$steps" :current="$step" class="mb-8"/>

    <x-ui.flash class="mb-5"/>

    @if ($step === 1)
        <form wire:submit="sendCode" class="space-y-5" novalidate>
            <x-ui.input name="mobile" label="شماره موبایل" type="tel" ltr inputmode="tel" autocomplete="tel" placeholder="۰۹۱۲۳۴۵۶۷۸۹" autofocus
                hint="کد تأیید با پیامک به این شماره ارسال می‌شود."/>

            <div class="space-y-1.5">
                <label class="flex items-start gap-3 text-sm leading-7 text-stone-700">
                    <input type="checkbox" wire:model="acceptTerms" class="mt-1.5 size-4 rounded border-stone-300 text-brand-700 focus:ring-brand-500">
                    <span>
                        <a href="{{ route('legal.terms') }}" target="_blank" class="font-semibold text-brand-700 underline underline-offset-4">قوانین و مقررات</a>
                        و
                        <a href="{{ route('legal.privacy') }}" target="_blank" class="font-semibold text-brand-700 underline underline-offset-4">سیاست حریم خصوصی</a>
                        هم‌مانا را خوانده‌ام و می‌پذیرم.
                    </span>
                </label>
                @error('acceptTerms')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
            </div>

            <x-ui.button type="submit" target="sendCode" block size="lg">دریافت کد تأیید</x-ui.button>
        </form>
    @elseif ($step === 2)
        @if ($alreadyRegistered)
            <x-ui.alert tone="info" title="این شماره قبلاً در هم‌مانا ثبت شده است">
                با همین شماره وارد شوید. اگر رمز عبور را به خاطر ندارید، آن را با پیامک بازیابی کنید.
            </x-ui.alert>
            <div class="mt-6 grid gap-3 sm:grid-cols-2">
                <x-ui.button :href="route('login')" block>ورود به حساب</x-ui.button>
                <x-ui.button :href="route('password.request')" variant="secondary" block>بازیابی رمز عبور</x-ui.button>
            </div>
        @else
            <form wire:submit="verifyCode" class="space-y-5" novalidate>
                <p class="leading-7 text-stone-600">
                    کد {{ fa_num(\App\Modules\Accounts\Services\OtpService::LENGTH) }} رقمی ارسال‌شده به
                    <span dir="ltr" class="font-bold text-stone-900">{{ \App\Support\Iran\Mobile::format($mobile) }}</span>
                    را وارد کنید.
                    <button type="button" wire:click="changeMobile" class="font-semibold text-brand-700 hover:underline">ویرایش شماره</button>
                </p>

                <x-ui.input name="code" label="کد تأیید" ltr inputmode="numeric" autocomplete="one-time-code" maxlength="12" autofocus
                    class="[&_input]:text-center [&_input]:text-2xl [&_input]:tracking-[0.5em]"/>

                <x-ui.button type="submit" target="verifyCode" block size="lg">تأیید شماره</x-ui.button>

                <div x-data="countdown({{ $resendIn }})" x-init="$watch('$wire.resendIn', v => start(v))" class="text-center text-sm text-stone-500">
                    <span x-show="left > 0">ارسال دوباره کد تا <span x-text="label" class="font-semibold tabular-nums"></span> دیگر</span>
                    <button type="button" x-show="left === 0" x-cloak wire:click="resend" wire:loading.attr="disabled" class="font-semibold text-brand-700 hover:underline">ارسال دوباره کد</button>
                </div>
            </form>
        @endif
    @else
        <form wire:submit="complete" class="space-y-5" novalidate>
            <x-ui.alert tone="success">شماره <span dir="ltr" class="font-bold">{{ \App\Support\Iran\Mobile::format($mobile) }}</span> تأیید شد.</x-ui.alert>
    @includeWhen($invited, 'referrals.invitee-reminder')

            @if ($center)
                <x-ui.input name="center_name" label="نام رسمی مرکز مشاوره" autofocus hint="همان نامی که در پروانه فعالیت مرکز آمده است."/>
            @endif
            <div class="grid gap-5 sm:grid-cols-2">
                <x-ui.input name="first_name" :label="$center ? 'نام نماینده مرکز' : 'نام'" autocomplete="given-name" :autofocus="! $center"/>
                <x-ui.input name="last_name" label="نام خانوادگی" autocomplete="family-name"/>
            </div>
            <p class="-mt-2 text-sm text-stone-500">نام را مطابق کارت ملی بنویسید؛ هنگام احراز هویت با اطلاعات ثبت احوال مقایسه می‌شود.</p>

            <x-ui.input name="password" type="password" label="رمز عبور" ltr autocomplete="new-password" hint="دست‌کم ۸ نویسه، شامل حرف و عدد."/>
            <x-ui.input name="password_confirmation" type="password" label="تکرار رمز عبور" ltr autocomplete="new-password"/>

            <x-ui.button type="submit" target="complete" block size="lg">{{ $center ? 'ساخت حساب و شروع درخواست' : 'ساخت حساب' }}</x-ui.button>
        </form>
    @endif

    <p class="mt-8 text-center text-sm text-stone-500">
        حساب دارید؟ <a href="{{ route('login') }}" class="font-semibold text-brand-700 hover:underline">وارد شوید</a>
    </p>
    <p class="mt-3 text-center text-sm text-stone-500">
        @if ($center)
            می‌خواهید برای آشنایی عضو شوید؟ <a href="{{ route('register') }}" class="font-semibold text-brand-700 hover:underline">ثبت‌نام عضو</a>
        @else
            مرکز مشاوره هستید؟ <a href="{{ route('center.register') }}" class="font-semibold text-brand-700 hover:underline">ثبت‌نام مرکز مشاوره</a>
        @endif
    </p>
</div>
