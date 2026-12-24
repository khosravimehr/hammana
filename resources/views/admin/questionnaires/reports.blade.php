<div>
    <a href="{{ route('admin.questionnaires.index') }}" class="mb-4 inline-flex items-center gap-1 text-sm font-semibold text-brand-700 hover:underline"><x-ui.icon name="arrow-left" class="size-4 rotate-180"/>پرسشنامه‌ها</a>
    <x-ui.page-header title="گزارش‌های ارزیابی هم‌خوانی" :description="'آمار تجمیعی؛ هیچ پاسخ فردی نمایش داده نمی‌شود. عددهای کمتر از '.fa_num($minGroup).' نفر برای حفظ حریم خصوصی پنهان می‌شوند و پرسش‌های حساس تفکیک پاسخ ندارند.'">
        <x-ui.button wire:click="refreshReport" target="refreshReport" size="sm" variant="secondary">به‌روزرسانی</x-ui.button>
    </x-ui.page-header>

    <div class="mb-6 grid gap-4 sm:grid-cols-3">
        <x-ui.stat label="نسخهٔ الگوریتم امتیازدهی" :value="$data['scoring_version']" icon="sparkles"/>
        <x-ui.stat label="شناسهٔ مجموعهٔ قواعد فعلی" :value="$data['ruleset_hash']" icon="document" tone="neutral" mono/>
        <x-ui.stat label="نتیجه‌های ذخیره‌شدهٔ فعلی" :value="fa_num(array_sum($data['calculations']))" :hint="collect($data['calculations'])->map(fn ($n, $s) => ['complete' => 'کامل', 'insufficient' => 'اطلاعات ناکافی', 'hard_incompatible' => 'ناهمخوانی قطعی'][$s].': '.fa_num($n))->join(' · ')" icon="users" tone="gold"/>
    </div>

    <x-ui.card title="پیشرفت پرسشنامه‌ها" class="mb-6" padding="p-0">
        <table class="w-full text-sm">
            <thead class="bg-stone-50 text-right text-xs text-stone-500"><tr><th class="px-4 py-3">پرسشنامه</th><th class="px-4 py-3">شروع‌کرده</th><th class="px-4 py-3">تکمیل‌کرده</th></tr></thead>
            <tbody class="divide-y divide-stone-100">
                @foreach ($data['questionnaires'] as $q)
                    <tr><td class="px-4 py-2.5">{{ $q['title'] }}</td><td class="px-4 py-2.5">{{ $q['started'] === null ? 'کمتر از '.fa_num($minGroup) : fa_num($q['started']) }}</td><td class="px-4 py-2.5">{{ $q['completed'] === null ? 'کمتر از '.fa_num($minGroup) : fa_num($q['completed']) }}</td></tr>
                @endforeach
            </tbody>
        </table>
    </x-ui.card>

    <x-ui.card title="پرسش‌ها" padding="p-0">
        <x-slot:actions><input type="search" wire:model.live.debounce.400ms="search" class="field h-9 w-56" placeholder="جست‌وجو در پرسش یا حوزه" aria-label="جست‌وجو"></x-slot:actions>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-stone-50 text-right text-xs text-stone-500"><tr><th class="px-4 py-3">پرسش</th><th class="px-4 py-3">حوزه</th><th class="px-4 py-3">پاسخ</th><th class="px-4 py-3">غیرقابل‌مذاکره</th><th class="px-4 py-3">تفکیک پاسخ‌ها</th></tr></thead>
                <tbody class="divide-y divide-stone-100">
                    @foreach ($questions as $q)
                        <tr class="align-top">
                            <td class="max-w-sm px-4 py-2.5 leading-7">{{ $q['title'] }}</td>
                            <td class="px-4 py-2.5 text-stone-600">{{ $q['domain'] }}</td>
                            <td class="px-4 py-2.5">{{ $q['answers'] === null ? '<'.fa_num($minGroup) : fa_num($q['answers']) }}</td>
                            <td class="px-4 py-2.5">{{ $q['deal_breakers'] === null ? '<'.fa_num($minGroup) : fa_num($q['deal_breakers']) }}</td>
                            <td class="px-4 py-2.5 text-xs text-stone-600">
                                @if ($q['sensitive'])<span class="text-stone-400">حساس؛ تفکیک نمایش داده نمی‌شود</span>
                                @elseif ($q['breakdown'] === [])<span class="text-stone-400">—</span>
                                @else
                                    @foreach ($q['breakdown'] as $b)<span class="me-3 inline-block">{{ $b['label'] }}: {{ $b['percent'] === null ? '<'.fa_num($minGroup).' نفر' : fa_num($b['percent']).'٪' }}</span>@endforeach
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </x-ui.card>
    <p class="mt-3 text-xs text-stone-500">گزارش یک ساعت نگه داشته می‌شود؛ زمان تهیه: {{ \App\Support\Iran\Jalali::dateTime(\Carbon\CarbonImmutable::parse($data['generated_at'])) }}</p>
</div>
