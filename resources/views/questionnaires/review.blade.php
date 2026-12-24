<div>
    <a href="{{ route('questionnaires.index') }}" class="mb-4 inline-flex items-center gap-1 text-sm font-semibold text-brand-700 hover:underline">
        <x-ui.icon name="arrow-left" class="size-4 rotate-180"/>پرسشنامه‌های من
    </a>
    <x-ui.page-header :title="'مرور پاسخ‌ها: '.$questionnaire->title" description="فقط شما این صفحه را می‌بینید. پاسخ‌هایی که دربارهٔ خودتان داده‌اید جدا از انتظاراتتان از همسر آینده نمایش داده شده است.">
        <x-ui.button :href="route('questionnaires.show', $questionnaire)" size="sm" icon="pencil">ویرایش پاسخ‌ها</x-ui.button>
    </x-ui.page-header>

    <div class="mb-6 flex flex-wrap items-center gap-3 text-sm text-stone-600">
        <x-ui.badge :tone="['not_started' => 'neutral', 'in_progress' => 'warning', 'completed' => 'success'][$progress->status] ?? 'neutral'">{{ $statusLabel }}</x-ui.badge>
        <span>{{ fa_num($progress->answered_count) }} از {{ fa_num($progress->visible_count) }} پرسش پاسخ داده شده ({{ fa_num($progress->percent()) }}٪)</span>
    </div>

    @forelse ($pages as $page)
        <section class="mb-6" aria-labelledby="rp-{{ $page['number'] }}">
            <div class="mb-3 flex items-center justify-between gap-3">
                <h2 id="rp-{{ $page['number'] }}" class="text-lg font-bold text-stone-900">{{ fa_num($page['number']) }}. {{ $page['title'] }}</h2>
                <a href="{{ route('questionnaires.show', ['questionnaire' => $questionnaire, 'page' => $page['number']]) }}" class="text-sm font-semibold text-brand-700 hover:underline">ویرایش این بخش</a>
            </div>
            <div class="divide-y divide-stone-100 rounded-(--radius-card) border border-stone-200 bg-white">
                @foreach ($page['questions'] as $q)
                    <article class="p-4 sm:p-5" data-review-question>
                        <div class="flex flex-wrap items-start justify-between gap-2">
                            <h3 class="max-w-3xl font-semibold leading-7 text-stone-900">{{ $q['title'] }}</h3>
                            <div class="flex flex-wrap gap-1.5">
                                @if ($q['required'])<x-ui.badge tone="danger">الزامی</x-ui.badge>@endif
                                @if ($q['sensitive'])<x-ui.badge tone="neutral"><x-ui.icon name="lock" class="size-3.5"/>حساس</x-ui.badge>@endif
                                @if ($q['reconfirm'])<x-ui.badge tone="warning">نیاز به تأیید دوباره</x-ui.badge>
                                @elseif (! $q['answered'])<x-ui.badge tone="neutral">بی‌پاسخ</x-ui.badge>@endif
                            </div>
                        </div>

                        @if ($q['undecided'])
                            <p class="mt-2 text-sm text-stone-600">هنوز تصمیم نگرفته‌ام.</p>
                        @elseif ($q['declined'])
                            <p class="mt-2 text-sm text-stone-600">ترجیح دادم پاسخ ندهم.</p>
                        @endif

                        @if ($q['about'] !== [] || $q['expect'] !== [])
                            <div class="mt-3 grid gap-3 md:grid-cols-2">
                                @if ($q['about'] !== [])
                                    <div class="rounded-xl bg-sand-50 p-3" data-facet-group="self">
                                        <p class="text-xs font-bold text-stone-500">اطلاعات مربوط به خودم</p>
                                        @foreach ($q['about'] as $line)
                                            <p class="mt-1 text-sm leading-7 text-stone-800">@if (count($q['about']) > 1)<span class="text-stone-500">{{ $line['label'] }}: </span>@endif<span class="font-semibold">{{ $line['value'] }}</span></p>
                                        @endforeach
                                    </div>
                                @endif
                                @if ($q['expect'] !== [])
                                    <div class="rounded-xl bg-brand-50 p-3" data-facet-group="expectation">
                                        <p class="text-xs font-bold text-brand-700">انتظارات من از همسر آینده</p>
                                        @foreach ($q['expect'] as $line)
                                            <p class="mt-1 text-sm font-semibold leading-7 text-stone-800">{{ $line['value'] }}</p>
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                        @endif

                        @if ($q['importance'] || $q['flexibility'] || $q['confidence'])
                            <p class="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-xs text-stone-500">
                                @if ($q['importance'])<span>اهمیت: <b class="text-stone-700">{{ $q['importance'] }}</b></span>@endif
                                @if ($q['flexibility'])<span>انعطاف: <b class="text-stone-700">{{ $q['flexibility'] }}</b></span>@endif
                                @if ($q['confidence'])<span>اطمینان: <b class="text-stone-700">{{ $q['confidence'] }}</b></span>@endif
                            </p>
                        @endif
                        @if ($q['explanation'])<p class="mt-2 text-sm leading-7 text-stone-600">توضیح شما: {{ $q['explanation'] }}</p>@endif
                        @if ($q['answered_at'])<p class="mt-2 text-xs text-stone-400">آخرین تغییر: {{ fa_date($q['answered_at']) }}</p>@endif
                    </article>
                @endforeach
            </div>
        </section>
    @empty
        <x-ui.empty icon="document" title="پرسشی برای نمایش نیست" text="با پاسخ‌های فعلی شما، پرسشی در این بخش لازم نیست."/>
    @endforelse
</div>
