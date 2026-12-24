<x-layouts.admin title="داشبورد">
    <x-ui.page-header title="داشبورد" description="نمای کلی هم‌مانا؛ همه اعداد مستقیماً از داده‌های سامانه خوانده می‌شود.">
        @if ($canStats)
            <nav class="flex gap-1 rounded-full bg-white p-1 ring-1 ring-stone-200" aria-label="بازه زمانی">
                @foreach ($periods as $value => $label)
                    <a href="{{ route('admin.dashboard', ['days' => $value]) }}" @class(['rounded-full px-3 py-1.5 text-sm font-semibold', 'bg-brand-700 text-white' => $days === $value, 'text-stone-600 hover:bg-stone-100' => $days !== $value])
                        @if ($days === $value) aria-current="page" @endif>{{ $label }}</a>
                @endforeach
            </nav>
        @endif
    </x-ui.page-header>

    {{-- Work queues: each visible to the permission that can act on it. --}}
    @php
        $queueCards = array_filter([
            auth()->user()->can('reports.view') ? ['گزارش‌های تخلف باز', $queues['open_reports'], route('admin.reports'), 'warning', 'danger'] : null,
            auth()->user()->can('photos.moderate') ? ['عکس‌های در انتظار بررسی', $queues['pending_photos'], route('admin.photos'), 'camera', 'gold'] : null,
            auth()->user()->can('identity.view') ? ['خطای موقت احراز هویت', $queues['identity_errors'], route('admin.identity', ['status' => 'error']), 'id-card', 'neutral'] : null,
            auth()->user()->can('counseling.review') ? ['درخواست‌های مراکز و مشاوران', $queues['counseling_reviews'], route('admin.counseling', ['status' => 'pending']), 'users', 'brand'] : null,
            auth()->user()->can('members.restrict') ? ['محدودیت‌های فعال', $queues['active_restrictions'], null, 'ban', 'neutral'] : null,
        ]);
    @endphp
    @if ($queueCards)
        <h2 class="mb-3 text-sm font-bold text-stone-500">کارهای در انتظار</h2>
        <div class="mb-8 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            @foreach ($queueCards as [$label, $value, $url, $icon, $tone])
                @if ($url)
                    <a href="{{ $url }}" class="block rounded-(--radius-card) transition hover:-translate-y-0.5"><x-ui.stat :label="$label" :value="fa_num($value)" :icon="$icon" :tone="$tone" class="h-full"/></a>
                @else
                    <x-ui.stat :label="$label" :value="fa_num($value)" :icon="$icon" :tone="$tone"/>
                @endif
            @endforeach
        </div>
    @endif

    @if ($canStats)
        @php $pct = fn ($v) => $v === null ? '—' : fa_num($v).'٪'; @endphp

        <h2 class="mb-3 text-sm font-bold text-stone-500">اعضا</h2>
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <x-ui.stat label="کل اعضا" :value="fa_num($members['total'])" :hint="'فعال: '.fa_num($members['active']).' · تعلیق: '.fa_num($members['suspended']).' · غیرفعال: '.fa_num($members['deactivated'])" icon="users"/>
            <x-ui.stat label="ثبت‌نام در این بازه" :value="fa_num($members['new'])" :hint="'پروفایل کامل (کل): '.fa_num($members['profiles_complete'])" icon="sparkles" tone="gold"/>
            <x-ui.stat label="احراز هویت کامل" :value="fa_num($members['verified'])" :hint="$members['total'] ? 'از کل اعضا: '.$pct(round($members['verified'] / $members['total'] * 100, 1)) : null" icon="id-card"/>
            <x-ui.stat label="عضویت‌های فعال" :value="fa_num($members['active_memberships'])" :hint="$members['pending_deletion'] ? 'در انتظار حذف حساب: '.fa_num($members['pending_deletion']) : 'آزمایشی، بسته و پاداش'" icon="shield" tone="neutral"/>
        </div>

        <div class="mt-6 grid gap-6 xl:grid-cols-3">
            <x-ui.card title="ثبت‌نام روزانه" :description="fa_num($days).' روز اخیر'" class="min-w-0 xl:col-span-2">
                @php $max = max(1, collect($daily)->max('total')); $step = max(1, (int) ceil(count($daily) / 15)); @endphp
                <div class="flex h-48 items-end gap-px sm:gap-1" role="img" aria-label="نمودار ثبت‌نام روزانه در {{ fa_num($days) }} روز اخیر">
                    @foreach ($daily as $day)
                        <div class="group relative flex h-full flex-1 flex-col justify-end">
                            <div class="rounded-t-sm bg-brand-600/85 transition group-hover:bg-gold-400" style="height: {{ max(2, round($day['total'] / $max * 100)) }}%"></div>
                            <span class="pointer-events-none absolute -top-7 left-1/2 z-10 hidden -translate-x-1/2 rounded bg-stone-900 px-1.5 py-0.5 text-xs whitespace-nowrap text-white group-hover:block">{{ fa_date($day['date'], 'j F') }}: {{ fa_num($day['total']) }}</span>
                        </div>
                    @endforeach
                </div>
                <div class="mt-2 flex gap-px text-center text-[0.65rem] text-stone-400 sm:gap-1">
                    @foreach ($daily as $i => $day)
                        <span class="flex-1">{{ $i % $step === 0 ? fa_date($day['date'], 'd') : '' }}</span>
                    @endforeach
                </div>
            </x-ui.card>

            <x-ui.card title="درخواست‌های آشنایی" :description="'ارسال‌شده در '.fa_num($days).' روز اخیر'">
                <dl class="space-y-2.5 text-sm">
                    <div class="flex justify-between"><dt class="text-stone-500">ارسال‌شده</dt><dd class="font-bold">{{ fa_num($intros['sent']) }}</dd></div>
                    <div class="flex justify-between"><dt class="text-stone-500">پذیرفته‌شده</dt><dd class="font-bold text-emerald-700">{{ fa_num($intros['accepted']) }}</dd></div>
                    <div class="flex justify-between"><dt class="text-stone-500">ردشده</dt><dd class="font-bold text-red-700">{{ fa_num($intros['rejected']) }}</dd></div>
                    <div class="flex justify-between"><dt class="text-stone-500">منقضی / لغوشده</dt><dd class="font-bold">{{ fa_num($intros['expired']) }} / {{ fa_num($intros['cancelled']) }}</dd></div>
                    <div class="flex justify-between border-t border-stone-100 pt-2.5"><dt class="text-stone-500">نرخ پذیرش</dt><dd class="font-bold">{{ $pct($intros['acceptance_rate']) }}</dd></div>
                    <div class="flex justify-between"><dt class="text-stone-500">نرخ رد</dt><dd class="font-bold">{{ $pct($intros['rejection_rate']) }}</dd></div>
                    <div class="flex justify-between border-t border-stone-100 pt-2.5"><dt class="text-stone-500">اکنون: در انتظار / آشنایی جاری</dt><dd class="font-bold">{{ fa_num($intros['pending']) }} / {{ fa_num($intros['active_now']) }}</dd></div>
                </dl>
                <p class="mt-3 text-xs leading-6 text-stone-400">نرخ‌ها از میان درخواست‌های تعیین‌تکلیف‌شده (پذیرش، رد، انقضا) حساب می‌شود.</p>
            </x-ui.card>
        </div>

        <div class="mt-6 grid gap-6 lg:grid-cols-2 xl:grid-cols-4">
            <x-ui.card title="پرداخت‌ها" :description="fa_num($days).' روز اخیر'">
                <dl class="space-y-2.5 text-sm">
                    <div class="flex justify-between gap-2"><dt class="text-stone-500">پرداخت موفق</dt><dd class="font-bold">{{ fa_num($payments['paid_count']) }}</dd></div>
                    <div class="flex justify-between gap-2"><dt class="text-stone-500">مبلغ</dt><dd class="font-bold">{{ fa_money($payments['paid_rial']) }}</dd></div>
                    <div class="flex justify-between gap-2"><dt class="text-stone-500">ناموفق / رهاشده</dt><dd class="font-bold">{{ fa_num($payments['failed_count']) }}</dd></div>
                    <div class="flex justify-between gap-2"><dt class="text-stone-500">نرخ موفقیت</dt><dd class="font-bold">{{ $pct($payments['success_rate']) }}</dd></div>
                    <div class="flex justify-between gap-2 border-t border-stone-100 pt-2.5"><dt class="text-stone-500">خرید بسته</dt><dd class="font-bold">{{ fa_num($payments['purchases']) }} · {{ fa_money($payments['purchase_rial']) }}</dd></div>
                    <div class="flex justify-between gap-2"><dt class="text-stone-500">بازپرداخت</dt><dd class="font-bold">{{ fa_num($payments['refunds']) }}</dd></div>
                </dl>
            </x-ui.card>
            <x-ui.card title="کیف پول‌ها">
                <dl class="space-y-2.5 text-sm">
                    <div class="flex justify-between gap-2"><dt class="text-stone-500">موجودی کل</dt><dd class="font-bold">{{ fa_money($wallets['total_balance']) }}</dd></div>
                    <div class="flex justify-between gap-2"><dt class="text-stone-500">کیف پول دارای موجودی</dt><dd class="font-bold">{{ fa_num($wallets['funded_wallets']) }}</dd></div>
                    <div class="flex justify-between gap-2 border-t border-stone-100 pt-2.5"><dt class="text-stone-500">واریز در بازه</dt><dd class="font-bold text-emerald-700">{{ fa_money($wallets['deposits']) }}</dd></div>
                    <div class="flex justify-between gap-2"><dt class="text-stone-500">خرج برای بسته</dt><dd class="font-bold">{{ fa_money($wallets['spent']) }}</dd></div>
                    <div class="flex justify-between gap-2"><dt class="text-stone-500">برداشت ثبت‌شده</dt><dd class="font-bold">{{ fa_money($wallets['withdrawals']) }}</dd></div>
                </dl>
            </x-ui.card>
            <x-ui.card title="معرفی دوستان" :description="fa_num($days).' روز اخیر'">
                <dl class="space-y-2.5 text-sm">
                    <div class="flex justify-between"><dt class="text-stone-500">دعوت</dt><dd class="font-bold">{{ fa_num($referrals['invited']) }}</dd></div>
                    <div class="flex justify-between"><dt class="text-stone-500">ثبت‌نام</dt><dd class="font-bold">{{ fa_num($referrals['registered']) }}</dd></div>
                    <div class="flex justify-between"><dt class="text-stone-500">معتبرشده</dt><dd class="font-bold text-emerald-700">{{ fa_num($referrals['qualified']) }}</dd></div>
                    <div class="flex justify-between"><dt class="text-stone-500">پاداش داده‌شده</dt><dd class="font-bold">{{ fa_num($referrals['rewards']) }}</dd></div>
                    <div class="flex justify-between"><dt class="text-stone-500">نامعتبر اعلام‌شده</dt><dd class="font-bold text-red-700">{{ fa_num($referrals['rejected']) }}</dd></div>
                </dl>
            </x-ui.card>
            <x-ui.card title="مشاوره">
                <dl class="space-y-2.5 text-sm">
                    <div class="flex justify-between"><dt class="text-stone-500">درخواست در بازه</dt><dd class="font-bold">{{ fa_num($counseling['requested']) }}</dd></div>
                    <div class="flex justify-between"><dt class="text-stone-500">پرونده باز</dt><dd class="font-bold">{{ fa_num($counseling['open']) }}</dd></div>
                    <div class="flex justify-between"><dt class="text-stone-500">در انتظار رضایت عضو</dt><dd class="font-bold">{{ fa_num($counseling['awaiting_consent']) }}</dd></div>
                    <div class="flex justify-between"><dt class="text-stone-500">پایان‌یافته در بازه</dt><dd class="font-bold">{{ fa_num($counseling['completed']) }}</dd></div>
                    <div class="flex justify-between"><dt class="text-stone-500">نوبت ثبت‌شده در بازه</dt><dd class="font-bold">{{ fa_num($counseling['appointments']) }}</dd></div>
                    <div class="flex justify-between border-t border-stone-100 pt-2.5"><dt class="text-stone-500">مراکز تأییدشده</dt><dd class="font-bold">{{ fa_num($counseling['centers']) }}</dd></div>
                </dl>
            </x-ui.card>
        </div>
    @endif

    <div class="mt-6 grid gap-6 xl:grid-cols-3">
        @can('members.view')
            <x-ui.card title="تازه‌ترین اعضا" padding="p-0" class="min-w-0">
                <x-slot:actions><a href="{{ route('admin.users.index', ['role' => 'member']) }}" class="text-sm font-semibold text-brand-700 hover:underline">همه</a></x-slot:actions>
                <ul class="divide-y divide-stone-100">
                    @forelse ($recentMembers as $member)
                        <li>
                            <a href="{{ route('admin.users.show', $member) }}" class="flex items-center justify-between gap-3 px-5 py-3 hover:bg-stone-50">
                                <span class="font-semibold text-stone-800">{{ $member->fullName() }}</span>
                                <span class="text-xs text-stone-500">{{ \App\Support\Iran\Jalali::ago($member->created_at) }}</span>
                            </a>
                        </li>
                    @empty
                        <li><x-ui.empty icon="users" title="هنوز عضوی ثبت‌نام نکرده است"/></li>
                    @endforelse
                </ul>
            </x-ui.card>
        @endcan

        @can('audit.view')
            <x-ui.card title="رخدادهای اخیر" class="min-w-0 xl:col-span-2" padding="p-0">
                <x-slot:actions><a href="{{ route('admin.audit') }}" class="text-sm font-semibold text-brand-700 hover:underline">گزارش کامل</a></x-slot:actions>
                @include('admin.partials.audit-table', ['logs' => $recentEvents])
            </x-ui.card>
        @endcan
    </div>
</x-layouts.admin>
