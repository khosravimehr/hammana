<div x-data x-on:questionnaire-page-changed.window="window.scrollTo({ top: 0, behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' })">
    <a href="{{ route('questionnaires.index') }}" class="mb-4 inline-flex items-center gap-1 text-sm font-semibold text-brand-700 hover:underline">
        <x-ui.icon name="arrow-left" class="size-4 rotate-180"/>پرسشنامه‌های من
    </a>
    @php $total = count($visible); $pct = $total > 0 ? (int) floor(100 * $answeredCount / $total) : 0; @endphp
    <x-ui.page-header :title="$questionnaire->title" :description="$questionnaire->description">
        <x-ui.badge tone="brand" class="text-sm" data-form-progress>{{ fa_num($answeredCount) }} از {{ fa_num($total) }} پرسش · {{ fa_num($pct) }}٪</x-ui.badge>
        <x-ui.button :href="route('questionnaires.review', $questionnaire)" variant="secondary" size="sm" icon="document">مرور پاسخ‌ها</x-ui.button>
    </x-ui.page-header>

    @if ($domain?->purpose_text)
        <p class="-mt-3 mb-5 max-w-3xl text-sm leading-7 text-stone-600">{{ $domain->purpose_text }}</p>
    @endif

    @if ($domainConsentNeeded)
        <x-ui.card title="پیش از شروع این بخش">
            <div class="space-y-3 text-sm leading-7 text-stone-700">
                <p>پرسش‌های «{{ $domain->title }}» دربارهٔ موضوعاتی حساس است. پاسخ دادن به آن‌ها اختیاری است و اگر نخواهید، هیچ اثر منفی‌ای بر پیشنهادها و پروفایل شما ندارد.</p>
                <ul class="list-inside list-disc space-y-1 text-stone-600">
                    <li>پاسخ‌ها رمزنگاری‌شده نگهداری می‌شوند و در پروفایل، جست‌وجو یا هیچ صفحه‌ای به کسی نشان داده نمی‌شوند.</li>
                    <li>فقط برای محاسبهٔ هم‌خوانی به کار می‌روند و در توضیح‌ها هم موضوع آن‌ها نام برده نمی‌شود.</li>
                    <li>کارکنان هم‌مانا به پاسخ‌های شما دسترسی ندارند.</li>
                    <li>هر زمان بخواهید می‌توانید رضایت را پس بگیرید؛ در این صورت همهٔ پاسخ‌های این بخش حذف می‌شود.</li>
                </ul>
            </div>
            <div class="mt-5 flex flex-wrap gap-3">
                <x-ui.button wire:click="grantConsent({{ $domain->id }})" target="grantConsent" icon="check">موافقم و ادامه می‌دهم</x-ui.button>
                <x-ui.button :href="route('questionnaires.index')" variant="secondary">بازگشت</x-ui.button>
            </div>
        </x-ui.card>
    @elseif ($pages === [])
        <x-ui.empty icon="document" title="پرسشی برای نمایش نیست" text="با پاسخ‌های فعلی شما، پرسشی در این بخش لازم نیست."/>
    @else
        <div class="mb-5">
            <div class="h-2 overflow-hidden rounded-full bg-stone-100" role="progressbar" aria-valuenow="{{ $pct }}" aria-valuemin="0" aria-valuemax="100" aria-label="پیشرفت این بخش">
                <div class="h-full rounded-full bg-brand-600 transition-all" style="width: {{ $pct }}%"></div>
            </div>
            <nav class="mt-3 flex flex-wrap gap-2" aria-label="صفحه‌های این بخش">
                @foreach ($pages as $i => $p)
                    <button type="button" wire:click="goTo({{ $i + 1 }})" @class([
                        'rounded-full px-3 py-1 text-xs font-semibold transition',
                        'bg-brand-700 text-white' => $i + 1 === $pageNumber,
                        'bg-white text-stone-600 ring-1 ring-stone-200 hover:bg-stone-50' => $i + 1 !== $pageNumber,
                    ]) @if ($i + 1 === $pageNumber) aria-current="step" @endif>{{ fa_num($i + 1) }}. {{ $p['title'] }}</button>
                @endforeach
            </nav>
        </div>

        <div class="mb-3 flex flex-wrap items-baseline justify-between gap-2">
            <h2 class="text-lg font-bold text-stone-800">{{ $current['title'] }}</h2>
            <span class="text-xs font-semibold text-stone-500" data-step>گام {{ fa_num($pageNumber) }} از {{ fa_num(count($pages)) }}</span>
        </div>
        <div class="space-y-4">
            @foreach ($current['items'] as $item)
                @include('questionnaires.partials.question', ['item' => $item])
            @endforeach
        </div>

        @if ($missingRequired !== [])
            <x-ui.alert tone="danger" title="پرسش‌های الزامی هنوز پاسخ ندارند" class="mt-6">
                <ul class="list-inside list-disc">@foreach ($missingRequired as $title)<li>{{ $title }}</li>@endforeach</ul>
            </x-ui.alert>
        @endif

        <div class="sticky bottom-4 z-10 mt-6 flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-stone-200 bg-white/95 p-3 shadow-(--shadow-raised) backdrop-blur">
            <p class="text-xs text-stone-500"><x-ui.icon name="check" class="inline size-4 text-emerald-600"/> پاسخ‌ها خودکار ذخیره می‌شوند؛ هر وقت خواستید ادامه دهید.</p>
            <div class="flex gap-2">
                @if ($pageNumber > 1)
                    <x-ui.button wire:click="goTo({{ $pageNumber - 1 }})" variant="secondary" size="sm">قبلی</x-ui.button>
                @endif
                @if ($pageNumber < count($pages))
                    <x-ui.button wire:click="goTo({{ $pageNumber + 1 }})" size="sm">بعدی</x-ui.button>
                @else
                    <x-ui.button wire:click="finish" target="finish" size="sm" icon="check">پایان این بخش</x-ui.button>
                @endif
            </div>
        </div>
    @endif
</div>
