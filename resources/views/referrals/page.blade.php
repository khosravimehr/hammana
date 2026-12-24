<div>
    <x-ui.page-header title="دعوت از دوستان"/>
    <p class="mb-5 text-sm leading-7 text-stone-700">
        @include('referrals.reward-terms')
        <a class="font-semibold text-brand-700 underline" href="{{ route('credits') }}">مشاهدهٔ اعتبار من</a>
    </p>

    @if ($notice)
        <x-ui.alert tone="success" class="mb-6">{{ $notice }}</x-ui.alert>
    @endif

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6">
            <x-ui.card title="پیشرفت تا پاداش بعدی">
                @php $pct = (int) round(100 * $progress['toward_next'] / $progress['threshold']); @endphp
                <p class="text-3xl font-extrabold text-brand-800">{{ fa_num($progress['toward_next']) }} <span class="text-base font-semibold text-stone-500">از {{ fa_num($progress['threshold']) }}</span></p>
                <div class="mt-3 h-2.5 overflow-hidden rounded-full bg-stone-100" role="progressbar" aria-valuenow="{{ $pct }}" aria-valuemin="0" aria-valuemax="100">
                    <div class="h-full rounded-full bg-gold-400" style="width: {{ $pct }}%"></div>
                </div>
                <p class="mt-3 text-sm text-stone-600">معرفی‌های موفق تاکنون: {{ fa_num($progress['qualified']) }} · پاداش‌های گرفته‌شده: {{ fa_num($progress['rewards']) }}</p>
            </x-ui.card>

            <x-ui.card title="دعوت با پیامک">
                <p class="text-sm leading-7 text-stone-700">برای دعوت از دوستان، باید هر دو مرحلهٔ احراز هویت شما تأیید شده باشد.</p>
                <p class="text-sm leading-7 text-stone-700">برای رسیدن به {{ fa_num($progress['threshold']) }} دعوت موفق، هر دعوت فقط زمانی حساب می‌شود که دوستتان با شماره‌ای که دعوت کرده‌اید ثبت‌نام کند، اطلاعات پروفایلش را کامل کند و در هر دو مرحلهٔ احراز هویت تأیید شود.</p>
                @if ($canInvite)
                    <form wire:submit="invite" class="mt-4 space-y-4" novalidate>
                        <x-ui.input name="mobile" label="شماره موبایل دوستتان" type="tel" ltr inputmode="tel" placeholder="۰۹۱۲۳۴۵۶۷۸۹"/>
                        <label class="flex items-start gap-3 text-sm text-stone-700">
                            <input type="checkbox" wire:model.live="includeName" class="mt-1 size-4 rounded border-stone-300 text-brand-700 focus:ring-brand-500">
                            <span>نام کوچکم ({{ auth()->user()->first_name }}) در پیامک نوشته شود<span class="block text-xs text-stone-500">اگر انتخاب نکنید، پیامک بدون نام شما و با عبارت «یکی از دوستانتان» فرستاده می‌شود.</span></span>
                        </label>
                        <div class="rounded-xl border border-stone-200 bg-stone-50 p-3">
                            <p class="text-xs font-semibold text-stone-500">متن پیامکی که فرستاده می‌شود</p>
                            <p class="mt-1 text-sm leading-7 text-stone-800" data-invite-preview>{{ $preview }}</p>
                        </div>
                        <x-ui.button type="submit" block target="invite" icon="phone">ارسال دعوت</x-ui.button>
                    </form>
                @else
                    <a class="mt-3 inline-block font-bold underline" href="{{ route('identity') }}">تکمیل احراز هویت</a>
                @endif
            </x-ui.card>
        </div>

        <x-ui.card title="دعوت‌های شما" class="lg:col-span-2" padding="p-0">
            @forelse ($referrals as $r)
                <div class="flex items-center justify-between gap-3 border-b border-stone-100 px-5 py-3 text-sm last:border-0" wire:key="ref-{{ $r->id }}">
                    <div>
                        <p dir="ltr" class="text-right font-semibold">{{ fa_num($r->invitee_mobile_masked) }}</p>
                        <p class="text-xs text-stone-500">{{ fa_date($r->created_at, 'j F Y') }}@if ($r->referral_reward_id) · در پاداش شمرده شد@endif</p>
                    </div>
                    <x-ui.badge :tone="$r->statusTone()">{{ $r->statusLabel() }}</x-ui.badge>
                </div>
            @empty
                <x-ui.empty icon="users" title="هنوز کسی را دعوت نکرده‌اید"/>
            @endforelse
        </x-ui.card>
    </div>
</div>
