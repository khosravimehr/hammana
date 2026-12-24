<x-layouts.app title="پیشخوان">
    @includeWhen($invited, 'referrals.invitee-reminder')
    <section class="relative mb-8 overflow-hidden rounded-(--radius-card) bg-brand-800 px-6 py-8 text-white sm:px-8">
        <div aria-hidden="true" class="pointer-events-none absolute -left-16 -top-20 size-64 rounded-full border-[2.25rem] border-gold-400/15"></div>
        <p class="relative text-sm text-brand-200">{{ fa_date(now(), 'l j F Y') }}</p>
        <h1 class="relative mt-2 text-2xl font-extrabold sm:text-3xl">سلام {{ $user->first_name }}، به هم‌مانا خوش آمدید.</h1>
        <p class="relative mt-2 max-w-2xl leading-8 text-brand-100">حساب شما فعال است. اطلاعات تماس و هویتی شما محرمانه می‌ماند و به هیچ عضوی نمایش داده نمی‌شود.</p>
        <x-ui.button :href="route('discover')" variant="gold" icon="search" class="relative mt-5">آشنایی با اعضا</x-ui.button>
    </section>

    @foreach ($warnings as $warning)
        <x-ui.alert tone="danger" title="اخطار از طرف هم‌مانا" class="mb-4">
            <p class="whitespace-pre-line">{{ $warning->message }}</p>
            <p class="text-xs opacity-80">{{ fa_date($warning->created_at, 'j F Y') }} · ادامه تخلف ممکن است به محدود یا تعلیق شدن حساب برسد.</p>
            <form method="POST" action="{{ route('warnings.acknowledge', $warning->id) }}" class="mt-2">
                @csrf
                <x-ui.button type="submit" size="sm" variant="secondary">خواندم و متوجه شدم</x-ui.button>
            </form>
        </x-ui.alert>
    @endforeach

    @if ($restrictions->isNotEmpty())
        <x-ui.alert tone="warning" title="محدودیت‌های فعال حساب شما" class="mb-6">
            <ul class="list-inside list-disc">
                @foreach ($restrictions as $restriction)
                    <li>{{ $restriction->type->memberText() }} {{ $restriction->ends_at ? '(تا '.fa_date($restriction->ends_at, 'j F Y').')' : '' }}</li>
                @endforeach
            </ul>
            <p class="text-xs opacity-80">برای پیگیری با پشتیبانی تماس بگیرید: <span dir="ltr">{{ config('zaryab.support_phone') }}</span></p>
        </x-ui.alert>
    @endif

    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <a href="{{ route('credits') }}" class="block"><x-ui.stat label="اعتبار معرفی قابل استفاده" :value="fa_num($summary['credits'])" icon="sparkles" class="h-full hover:border-brand-300"/></a>
        <a href="{{ route('wallet') }}" class="block"><x-ui.stat label="موجودی کیف پول" :value="fa_money($summary['balance'])" icon="briefcase" tone="gold" class="h-full hover:border-brand-300"/></a>
        <a href="{{ route('requests') }}" class="block"><x-ui.stat label="درخواست در انتظار (دریافتی / ارسالی)" :value="fa_num($summary['incoming']).' / '.fa_num($summary['outgoing'])" :hint="'آشنایی‌های جاری: '.fa_num($summary['accepted'])" icon="heart" class="h-full hover:border-brand-300"/></a>
        <a href="{{ route('referrals') }}" class="block"><x-ui.stat label="معرفی دوستان" :value="fa_num($summary['referrals']['toward_next']).' از '.fa_num($summary['referrals']['threshold'])" :hint="'تا پاداش بعدی · پیام‌های خوانده‌نشده: '.fa_num($summary['unreadMessages'])" icon="users" tone="neutral" class="h-full hover:border-brand-300"/></a>
    </div>

    <x-ui.card title="آماده شدن برای آشنایی" :description="fa_num($readyCount).' از '.fa_num(count($checklist)).' مرحله انجام شده است'" class="mb-6">
        <ol class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            @foreach ($checklist as $i => $item)
                <li @class(['flex flex-col rounded-2xl border p-4', 'border-emerald-200 bg-emerald-50/50' => $item['done'], 'border-stone-200' => ! $item['done']])>
                    <div class="flex items-center gap-3">
                        <span @class(['grid size-8 shrink-0 place-items-center rounded-full text-sm font-bold', 'bg-emerald-600 text-white' => $item['done'], 'bg-stone-100 text-stone-600' => ! $item['done']])>
                            @if ($item['done'])<x-ui.icon name="check" class="size-4"/>@else{{ fa_num($i + 1) }}@endif
                        </span>
                        <p class="font-bold text-stone-900">{{ $item['title'] }}</p>
                    </div>
                    <p class="mt-2 flex-1 text-sm leading-7 text-stone-600">{{ $item['text'] }}</p>
                    <a href="{{ $item['url'] }}" class="mt-3 inline-flex items-center gap-1 text-sm font-semibold text-brand-700 hover:underline">
                        {{ $item['action'] }}<x-ui.icon name="chevron-left" class="size-4"/>
                    </a>
                </li>
            @endforeach
        </ol>
        <p class="mt-4 text-xs leading-6 text-stone-500">برای ارسال درخواست آشنایی، هر دو مرحله احراز هویت لازم است. دیدن پروفایل‌ها پیش از آن هم ممکن است.</p>
    </x-ui.card>

    @php $qt = $questionnaires['totals']; @endphp
    <x-ui.card title="پرسشنامه‌های من" :description="fa_num($qt['completed']).' از '.fa_num($qt['count']).' پرسشنامه تکمیل شده · '.fa_num($qt['percent']).'٪ از همهٔ پرسش‌ها'" class="mb-6" data-dashboard-questionnaires>
        <x-slot:actions>
            <x-ui.button :href="route('questionnaires.index')" size="sm" icon="document">پرسشنامه‌های من</x-ui.button>
        </x-slot:actions>
        <div class="mb-4 h-2 overflow-hidden rounded-full bg-stone-100" role="progressbar" aria-valuenow="{{ $qt['percent'] }}" aria-valuemin="0" aria-valuemax="100" aria-label="تکمیل پرسشنامه‌ها">
            <div class="h-full rounded-full bg-brand-600" style="width: {{ $qt['percent'] }}%"></div>
        </div>
        <div class="space-y-2 text-sm leading-7">
            @foreach ($questionnaires['new'] as $c)
                <p class="flex items-center gap-2"><x-ui.badge tone="brand">تازه</x-ui.badge>پرسشنامهٔ «<a href="{{ route('questionnaires.show', $c['questionnaire']) }}" class="font-semibold text-brand-700 hover:underline">{{ $c['questionnaire']->title }}</a>» برای شما منتشر شده است.</p>
            @endforeach
            @foreach ($qt['required_open'] as $c)
                <p class="flex items-center gap-2"><x-ui.badge tone="danger">الزامی</x-ui.badge>«<a href="{{ route('questionnaires.show', $c['questionnaire']) }}" class="font-semibold text-brand-700 hover:underline">{{ $c['questionnaire']->title }}</a>» هنوز کامل نشده است.</p>
            @endforeach
            @if ($qt['in_progress'] > 0)
                <p class="flex items-center gap-2"><x-ui.badge tone="warning">نیمه‌کاره</x-ui.badge>{{ fa_num($qt['in_progress']) }} پرسشنامه را شروع کرده‌اید؛ از همان‌جا ادامه دهید.</p>
            @endif
            @if ($readiness['ready'])
                <p class="flex items-center gap-2 text-emerald-800"><x-ui.icon name="check-circle" class="size-5 text-emerald-600"/>پاسخ‌های شما برای تحلیل کامل هم‌خوانی کافی است.</p>
            @else
                <p class="flex items-center gap-2 text-stone-600"><x-ui.icon name="info" class="size-5 text-brand-600"/>برای تحلیل کامل هم‌خوانی به پاسخ‌های بیشتری نیاز است ({{ fa_num($readiness['valid_domains']) }} از {{ fa_num($readiness['min_valid_domains']) }} حوزهٔ لازم آماده است).</p>
            @endif
        </div>
    </x-ui.card>

    <div class="grid gap-6 lg:grid-cols-3">
        <x-ui.card title="حساب کاربری" class="lg:col-span-1">
            <dl class="space-y-4 text-sm">
                <div class="flex items-center justify-between gap-3">
                    <dt class="text-stone-500">وضعیت</dt>
                    <dd><x-ui.badge :tone="$user->status->tone()">{{ $user->status->label() }}</x-ui.badge></dd>
                </div>
                <div class="flex items-center justify-between gap-3">
                    <dt class="text-stone-500">شماره موبایل</dt>
                    <dd class="flex items-center gap-2"><span dir="ltr" class="font-semibold">{{ mask_mobile($user->mobile) }}</span><x-ui.badge tone="success"><x-ui.icon name="check" class="size-3.5"/>تأییدشده</x-ui.badge></dd>
                </div>
                @php $ms = app(\App\Modules\Membership\Services\MembershipService::class); $msEnd = $ms->endsAt($user->id); @endphp
                <div class="flex items-center justify-between gap-3">
                    <dt class="text-stone-500">عضویت</dt>
                    <dd>
                        @if ($ms->isActive($user->id))
                            <a href="{{ route('membership') }}" class="font-semibold text-emerald-700 hover:underline">فعال تا {{ fa_date($msEnd, 'j F') }}</a>
                        @else
                            <a href="{{ route('membership') }}" class="font-semibold text-gold-800 hover:underline">غیرفعال؛ تهیه بسته</a>
                        @endif
                    </dd>
                </div>
                <div class="flex items-center justify-between gap-3">
                    <dt class="text-stone-500">ثبت‌نام</dt>
                    <dd class="font-semibold">{{ fa_date($user->created_at, 'j F Y') }}</dd>
                </div>
            </dl>
        </x-ui.card>

        <x-ui.card title="اعلان‌ها" class="lg:col-span-2">
            <x-slot:actions>
                @if ($unreadCount > 0)<x-ui.badge tone="warning">{{ fa_num($unreadCount) }} خوانده‌نشده</x-ui.badge>@endif
            </x-slot:actions>
            @forelse ($notifications as $notification)
                <div class="flex gap-3 border-b border-stone-100 py-3 last:border-0 first:pt-0">
                    <span class="mt-1 size-2 shrink-0 rounded-full {{ $notification->read_at ? 'bg-stone-300' : 'bg-gold-400' }}"></span>
                    <div>
                        @if (! empty($notification->data['url']))
                            <a href="{{ $notification->data['url'] }}" class="text-sm leading-7 text-stone-800 hover:text-brand-700 hover:underline">{{ $notification->data['message'] ?? '' }}</a>
                        @else
                            <p class="text-sm leading-7 text-stone-800">{{ $notification->data['message'] ?? '' }}</p>
                        @endif
                        <p class="text-xs text-stone-500">{{ \App\Support\Iran\Jalali::ago($notification->created_at) }}</p>
                    </div>
                </div>
            @empty
                <x-ui.empty icon="bell" title="اعلان تازه‌ای ندارید" text="پیام‌های مهم درباره حساب و درخواست‌های آشنایی اینجا نمایش داده می‌شود."/>
            @endforelse
        </x-ui.card>

        <x-ui.card title="امنیت حساب" class="lg:col-span-3">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div class="flex items-start gap-3">
                    <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-brand-50 text-brand-700"><x-ui.icon name="shield" class="size-6"/></span>
                    <div class="text-sm leading-7 text-stone-600">
                        <p>آخرین ورود: <span class="font-semibold text-stone-800">{{ $user->last_login_at ? \App\Support\Iran\Jalali::dateTime($user->last_login_at) : 'همین حالا' }}</span></p>
                        <p>هم‌مانا هرگز رمز عبور یا کد تأیید را از شما نمی‌پرسد. این کدها را در اختیار هیچ‌کس قرار ندهید.</p>
                    </div>
                </div>
                <x-ui.button :href="route('account.security')" variant="secondary" icon="lock">مدیریت امنیت حساب</x-ui.button>
            </div>
        </x-ui.card>
    </div>
</x-layouts.app>
