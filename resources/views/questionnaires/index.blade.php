<div>
    <x-ui.page-header title="پرسشنامه‌های من" description="پاسخ‌های شما فقط برای پیشنهاد افراد هم‌خوان‌تر و توضیح نقاط مشترک و موضوعات گفت‌وگو به کار می‌رود. پاسخ‌ها خودکار ذخیره می‌شوند و هر وقت خواستید می‌توانید ادامه دهید یا آن‌ها را تغییر دهید.">
        <x-ui.badge tone="brand" class="text-sm" data-overall>{{ fa_num($totals['percent']) }}٪ تکمیل</x-ui.badge>
    </x-ui.page-header>

    @if (session('status'))<x-ui.alert tone="success" class="mb-4" data-flash>{{ session('status') }}</x-ui.alert>@endif
    @if ($notice)<x-ui.alert tone="success" class="mb-4">{{ $notice }}</x-ui.alert>@endif

    {{-- Reminders --}}
    <div class="mb-6 space-y-3">
        @if ($new !== [])
            <x-ui.alert tone="info" title="پرسشنامهٔ تازه برای شما" data-new-questionnaires>
                @foreach ($new as $c)<a href="{{ route('questionnaires.show', $c['questionnaire']) }}" class="font-semibold underline">{{ $c['questionnaire']->title }}</a>@if (! $loop->last)، @endif @endforeach
                منتشر شده است.
            </x-ui.alert>
        @endif
        @if ($totals['required_open'] !== [])
            <x-ui.alert tone="warning" title="پرسشنامه‌های الزامی">
                @foreach ($totals['required_open'] as $c)<a href="{{ route('questionnaires.show', $c['questionnaire']) }}" class="font-semibold underline">{{ $c['questionnaire']->title }}</a>@if (! $loop->last)، @endif @endforeach
                هنوز کامل نشده است.
                @if (collect($totals['required_open'])->contains(fn ($c) => $c['questionnaire']->isBasic())) تکمیل پرسشنامهٔ پایه برای ارسال درخواست آشنایی لازم است.@endif
            </x-ui.alert>
        @endif
        @if ($totals['in_progress'] > 0)
            <x-ui.alert tone="info" data-in-progress>{{ fa_num($totals['in_progress']) }} پرسشنامهٔ نیمه‌کاره دارید؛ پاسخ‌های قبلی ذخیره شده‌اند و از همان‌جا ادامه می‌دهید.</x-ui.alert>
        @endif
        @if ($reconfirm !== [])
            <x-ui.alert tone="warning" title="چند پاسخ نیاز به تأیید دوباره دارد">
                <p>این پرسش‌ها پس از پاسخ شما تغییر کرده‌اند و تا تأیید نکنید در محاسبه به کار نمی‌روند:</p>
                <ul class="list-inside list-disc">
                    @foreach ($reconfirm as $r)<li><a href="{{ route('questionnaires.show', $r['questionnaire']) }}" class="underline">{{ $r['title'] }}</a></li>@endforeach
                </ul>
            </x-ui.alert>
        @endif
    </div>

    {{-- Summary --}}
    <div class="mb-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <x-ui.stat label="تکمیل کل پرسشنامه‌ها" :value="fa_num($totals['percent']).'٪'" :hint="fa_num($totals['answered']).' از '.fa_num($totals['visible']).' پرسش'" icon="chart"/>
        <x-ui.stat label="تکمیل‌شده" :value="fa_num($totals['completed'])" :hint="'از '.fa_num($totals['count']).' پرسشنامه'" icon="check-circle" tone="brand"/>
        <x-ui.stat label="در حال پاسخ / شروع نشده" :value="fa_num($totals['in_progress']).' / '.fa_num($totals['not_started'])" icon="clock" tone="gold"/>
        <x-ui.stat label="آمادگی برای تحلیل هم‌خوانی" :value="$analysis['readiness']['ready'] ? 'کافی' : 'ناکافی'" :hint="fa_num($analysis['readiness']['valid_domains']).' از '.fa_num($analysis['readiness']['min_valid_domains']).' حوزهٔ لازم'" icon="sparkles" :tone="$analysis['readiness']['ready'] ? 'brand' : 'neutral'"/>
    </div>

    @if ($basic)
        <h2 class="mb-3 text-lg font-bold text-stone-900">گام اول</h2>
        <div class="mb-8">@include('questionnaires.partials.card', ['card' => $basic, 'featured' => true])</div>
    @endif

    <h2 class="text-lg font-bold text-stone-900">ارزیابی تفصیلی</h2>
    <p class="mb-3 text-sm leading-7 text-stone-600">هر بخش جداگانه است؛ به هر ترتیبی خواستید پاسخ دهید. هرچه بخش‌های بیشتری کامل شود، پیشنهادها و توضیح‌های هم‌خوانی دقیق‌تر می‌شود.</p>
    @if ($domains->isEmpty())
        <x-ui.empty icon="document" title="پرسشنامهٔ دیگری برای شما فعال نیست" text="وقتی پرسشنامهٔ تازه‌ای برای شما منتشر شود، اینجا و در منو اعلام می‌شود."/>
    @else
        <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            @foreach ($domains as $card)
                @include('questionnaires.partials.card', ['card' => $card])
            @endforeach
        </div>
    @endif

    {{-- Compatibility analysis --}}
    @php $r = $analysis['readiness']; @endphp
    <x-ui.card title="وضعیت تحلیل هم‌خوانی" description="هم‌خوانی هر دو نفر فقط در حوزه‌هایی محاسبه می‌شود که هر دو به اندازهٔ کافی پاسخ داده باشند. تا وقتی اطلاعات کافی نباشد، هیچ نتیجه یا عددی نمایش داده نمی‌شود." class="mt-8" id="analysis">
        <div @class(['rounded-xl p-4 text-sm leading-7', 'bg-emerald-50 text-emerald-900' => $r['ready'], 'bg-amber-50 text-amber-900' => ! $r['ready']]) data-readiness="{{ $r['ready'] ? 'ready' : 'not-ready' }}">
            @if ($r['ready'])
                پاسخ‌های شما برای تحلیل کامل هم‌خوانی کافی است ({{ fa_num($r['valid_domains']) }} حوزهٔ آماده). برای هر فرد، نتیجه وقتی کامل است که او هم به همین حوزه‌ها پاسخ داده باشد.
            @else
                هنوز اطلاعات کافی برای تحلیل کامل هم‌خوانی ندارید: دست‌کم {{ fa_num($r['min_valid_domains']) }} حوزه باید آماده باشد و اکنون {{ fa_num($r['valid_domains']) }} حوزه آماده است. تا آن زمان پیشنهادها بر پایهٔ پروفایل و پرسشنامهٔ پایه است.
            @endif
        </div>

        @if ($analysis['domains'] !== [])
            <div class="mt-4 grid gap-x-6 gap-y-2 sm:grid-cols-2">
                @foreach ($analysis['domains'] as $d)
                    <div class="flex items-center justify-between gap-3 border-b border-stone-100 py-2 text-sm" data-domain-ready="{{ $d['ready'] ? 1 : 0 }}">
                        <span class="flex min-w-0 items-center gap-2">
                            <x-ui.icon :name="$d['ready'] ? 'check-circle' : 'clock'" @class(['size-4 shrink-0', 'text-emerald-600' => $d['ready'], 'text-stone-400' => ! $d['ready']])/>
                            <span class="truncate font-semibold text-stone-800">{{ $d['title'] }}</span>
                        </span>
                        <span class="flex shrink-0 items-center gap-2 text-xs text-stone-500">
                            {{ fa_num($d['answered']) }} از {{ fa_num($d['applicable']) }}
                            @if (! $d['ready'] && $d['questionnaire'])<a href="{{ route('questionnaires.show', $d['questionnaire']) }}" class="font-semibold text-brand-700 hover:underline">پاسخ بیشتر</a>@endif
                        </span>
                    </div>
                @endforeach
            </div>
            @if ($analysis['needs_more'] !== [])
                <p class="mt-3 text-xs leading-6 text-stone-500">هر حوزه وقتی آماده است که دست‌کم چند پرسش امتیازدار آن (معمولاً ۳) و بخش عمدهٔ پرسش‌های مهمش پاسخ داشته باشد. «هنوز تصمیم نگرفته‌ام» و «ترجیح می‌دهم پاسخ ندهم» پذیرفته است، اما در محاسبه به کار نمی‌رود.</p>
            @endif
        @endif

        <h3 class="mt-6 font-bold text-stone-900">نتیجه با آشنایی‌های شما</h3>
        @forelse ($analysis['results'] as $res)
            <div class="mt-3 rounded-xl border border-stone-200 p-4" data-result>
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <a href="{{ route('members.show', $res['profile']) }}" class="font-semibold text-stone-900 hover:text-brand-700">{{ $res['name'] }}</a>
                    <x-ui.badge :tone="$res['tone']">{{ $res['band_label'] }}</x-ui.badge>
                </div>
                @if ($res['status'] === 'insufficient')
                    <p class="mt-2 text-sm text-stone-600">هنوز بخش‌های مشترک کافی پاسخ داده نشده است، پس نتیجهٔ کلی اعلام نمی‌شود.</p>
                @endif
                @foreach ([...$res['strengths'], ...$res['discuss']] as $sentence)<p class="mt-1 text-sm leading-7 text-stone-600">{{ $sentence }}</p>@endforeach
                @if ($res['deal_breaker_note'])<p class="mt-1 text-sm leading-7 text-red-700">{{ $res['deal_breaker_note'] }}</p>@endif
            </div>
        @empty
            <p class="mt-2 text-sm text-stone-500">پس از پذیرفته شدن یک درخواست آشنایی، خلاصهٔ هم‌خوانی شما با آن فرد اینجا هم نمایش داده می‌شود. برای دیگر اعضا، نتیجه در صفحهٔ پروفایلشان آمده است.</p>
        @endforelse
        <p class="mt-4 text-xs leading-6 text-stone-500">نتیجه، راهنمای گفت‌وگوست؛ پیش‌بینی یا تضمین موفقیت ازدواج نیست. پاسخ‌های خصوصی هیچ‌کس به دیگری نشان داده نمی‌شود.</p>
    </x-ui.card>

    <x-ui.card title="موارد غیرقابل‌مذاکرهٔ شما" description="کسانی که پاسخشان با انتظار شما در این موارد هم‌خوان نیست، به شما پیشنهاد نمی‌شوند و شما هم به آن‌ها پیشنهاد نمی‌شوید. اگر کسی به آن پرسش پاسخ نداده باشد، حذف نمی‌شود." class="mt-6">
        @forelse ($dealBreakers as $db)
            <div class="flex items-center justify-between gap-3 border-b border-stone-100 py-2.5 text-sm last:border-0">
                <span class="font-semibold text-stone-800">{{ $db['title'] }}</span>
                <a href="{{ route('questionnaires.show', $db['questionnaire']) }}" class="text-brand-700 hover:underline">ویرایش</a>
            </div>
        @empty
            <p class="text-sm text-stone-500">هیچ موردی را غیرقابل‌مذاکره نکرده‌اید. در پرسش‌هایی که اجازه می‌دهند، می‌توانید اهمیت را «غیرقابل‌مذاکره» بگذارید.</p>
        @endforelse
    </x-ui.card>
</div>
