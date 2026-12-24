<div>
    <a href="{{ route('admin.questionnaires.edit', ['questionnaire' => $questionnaire, 'v' => $version->id]) }}" class="mb-4 inline-flex items-center gap-1 text-sm font-semibold text-brand-700 hover:underline"><x-ui.icon name="arrow-left" class="size-4 rotate-180"/>بازگشت به ویرایش</a>
    <x-ui.page-header :title="'پیش‌نمایش: '.$questionnaire->title" :description="'نسخهٔ '.fa_num($version->version).' ('.$version->status->label().'). پرسش‌ها همان‌طور که اعضا می‌بینند نمایش داده شده‌اند؛ ورودی‌ها غیرفعال‌اند و پرسش‌های شرطی با برچسب مشخص شده‌اند.'"/>
    <div class="mx-auto max-w-3xl space-y-4">
        @foreach ($items as $item)
            <div>
                @if ($item['conditions'] !== [])
                    <p class="mb-1 text-xs font-semibold text-brand-700">
                        شرطی: نمایش وقتی
                        @foreach ($item['conditions'] as $g => $group){{ $g > 0 ? ' یا ' : '' }}@foreach ($group as $c){{ $loop->first ? '' : ' و ' }}«{{ $c['key'] }}» {{ \App\Modules\Questionnaires\Models\QuestionCondition::OPERATORS[$c['operator']] ?? $c['operator'] }} {{ is_array($c['value']) ? implode('، ', $c['value']) : $c['value'] }}@endforeach @endforeach
                    </p>
                @endif
                <fieldset disabled>@include('questionnaires.partials.question', ['item' => $item])</fieldset>
            </div>
        @endforeach
    </div>
</div>
