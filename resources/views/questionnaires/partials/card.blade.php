@php
    /** @var array $card */
    $q = $card['questionnaire'];
    $tone = ['not_started' => 'neutral', 'in_progress' => 'warning', 'completed' => 'success'][$card['status']];
@endphp
<article @class([
    'flex flex-col rounded-(--radius-card) border bg-white p-5 shadow-sm',
    'border-brand-300 ring-1 ring-brand-100' => $card['is_new'] || ($featured ?? false),
    'border-stone-200' => ! ($card['is_new'] || ($featured ?? false)),
]) wire:key="q-card-{{ $q->id }}" data-questionnaire-card="{{ $q->id }}">
    <div class="flex flex-wrap items-start justify-between gap-2">
        <div class="min-w-0">
            <p class="text-xs font-semibold text-brand-700">{{ $card['category'] }}</p>
            <h3 class="mt-0.5 font-bold leading-7 text-stone-900">{{ $q->title }}</h3>
        </div>
        <div class="flex flex-wrap gap-1.5">
            @if ($card['is_new'])<x-ui.badge tone="brand">تازه</x-ui.badge>@endif
            @if ($card['required'])<x-ui.badge tone="danger">الزامی</x-ui.badge>@endif
            <x-ui.badge :tone="$tone" data-status="{{ $card['status'] }}">{{ $card['status_label'] }}</x-ui.badge>
        </div>
    </div>

    @if ($q->description)<p class="mt-2 text-sm leading-7 text-stone-600">{{ $q->description }}</p>@endif
    @if ($card['purpose'])
        <details class="mt-1 text-sm text-stone-600">
            <summary class="cursor-pointer font-semibold text-brand-700">چرا این بخش مهم است؟</summary>
            <p class="mt-1 leading-7">{{ $card['purpose'] }}</p>
        </details>
    @endif

    <dl class="mt-3 grid grid-cols-2 gap-x-4 gap-y-1.5 text-xs text-stone-500 sm:grid-cols-4">
        <div><dt>پرسش‌ها</dt><dd class="font-semibold text-stone-800">{{ fa_num($card['total']) }}</dd></div>
        <div><dt>پاسخ‌داده</dt><dd class="font-semibold text-stone-800" data-answered>{{ fa_num($card['answered']) }}</dd></div>
        <div><dt>زمان تقریبی</dt><dd class="font-semibold text-stone-800">{{ fa_num($card['minutes']) }} دقیقه</dd></div>
        <div><dt>آخرین تغییر</dt><dd class="font-semibold text-stone-800">{{ $card['updated_at'] ? fa_date($card['updated_at']) : '—' }}</dd></div>
    </dl>

    <div class="mt-3 flex items-center gap-3">
        <div class="h-2 flex-1 overflow-hidden rounded-full bg-stone-100" role="progressbar" aria-valuenow="{{ $card['percent'] }}" aria-valuemin="0" aria-valuemax="100" aria-label="پیشرفت {{ $q->title }}">
            <div class="h-full rounded-full {{ $card['status'] === 'completed' ? 'bg-emerald-600' : 'bg-brand-600' }}" style="width: {{ $card['percent'] }}%"></div>
        </div>
        <span class="text-xs font-bold text-stone-700" data-percent>{{ fa_num($card['percent']) }}٪</span>
    </div>

    @if ($card['required_left'] > 0)
        <p class="mt-2 text-xs font-semibold text-red-700">{{ fa_num($card['required_left']) }} پرسش الزامی مانده است{{ $q->isBasic() ? ' (برای ارسال درخواست آشنایی لازم است)' : '' }}.</p>
    @endif
    @if ($card['sensitive'])
        <p class="mt-2 flex items-center gap-1 text-xs text-stone-500"><x-ui.icon name="lock" class="size-3.5"/>موضوع حساس: فقط با رضایت شما و بدون نمایش به دیگران.</p>
    @endif

    <div class="mt-4 flex flex-wrap items-center gap-2 border-t border-stone-100 pt-3">
        @if ($card['status'] === 'not_started')
            <x-ui.button :href="route('questionnaires.show', $q)" size="sm" icon="arrow-left">شروع</x-ui.button>
        @elseif ($card['status'] === 'in_progress')
            <x-ui.button :href="route('questionnaires.show', $q)" size="sm" icon="arrow-left">ادامه</x-ui.button>
            <x-ui.button :href="route('questionnaires.review', $q)" size="sm" variant="secondary">مرور پاسخ‌ها</x-ui.button>
        @else
            <x-ui.button :href="route('questionnaires.review', $q)" size="sm" icon="document">مرور پاسخ‌ها</x-ui.button>
            <x-ui.button :href="route('questionnaires.show', $q)" size="sm" variant="secondary">ویرایش</x-ui.button>
        @endif
        @if ($card['sensitive'] && $card['consented'])
            <button type="button" wire:click="revokeConsent({{ $card['domain']->id }})" wire:confirm="با پس گرفتن رضایت، همهٔ پاسخ‌های این بخش حذف می‌شود. ادامه می‌دهید؟" class="ms-auto text-xs text-stone-500 hover:text-red-700 hover:underline">پس گرفتن رضایت</button>
        @endif
    </div>
</article>
