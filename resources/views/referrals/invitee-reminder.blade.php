<x-ui.alert tone="info" title="دعوت شما چه زمانی حساب می‌شود؟" class="mb-4">
    برای اینکه دعوت شما جزو {{ fa_num(max(1, (int) setting('referrals.threshold'))) }} دعوت موفق دوستتان حساب شود، باید اطلاعات پروفایلتان را کامل کنید و هر دو مرحلهٔ احراز هویت شما تأیید شود. ثبت‌نام به‌تنهایی کافی نیست.
    @auth
        <div class="mt-2 flex flex-wrap gap-4 font-semibold">
            <a class="underline" href="{{ route('profile.edit') }}">تکمیل پروفایل</a>
            <a class="underline" href="{{ route('identity') }}">احراز هویت</a>
        </div>
    @endauth
</x-ui.alert>
