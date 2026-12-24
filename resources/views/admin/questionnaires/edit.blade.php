<div>
    <a href="{{ route('admin.questionnaires.index') }}" class="mb-4 inline-flex items-center gap-1 text-sm font-semibold text-brand-700 hover:underline"><x-ui.icon name="arrow-left" class="size-4 rotate-180"/>همهٔ پرسشنامه‌ها</a>
    <x-ui.page-header :title="$questionnaire->title" :description="$questionnaire->description">
        @if ($version)
            <x-ui.button :href="route('admin.questionnaires.preview', ['questionnaire' => $questionnaire, 'v' => $version->id])" variant="secondary" size="sm">پیش‌نمایش برای اعضا</x-ui.button>
        @endif
    </x-ui.page-header>

    @if ($notice)<x-ui.alert tone="success" class="mb-4">{{ $notice }}</x-ui.alert>@endif

    <div class="mb-5 flex flex-wrap items-center gap-2 text-sm">
        <span class="text-stone-500">نسخه‌ها:</span>
        @foreach ($versions as $v)
            <a href="{{ route('admin.questionnaires.edit', ['questionnaire' => $questionnaire, 'v' => $v->id]) }}"
               @class(['rounded-full px-3 py-1 text-xs font-semibold ring-1', 'bg-brand-700 text-white ring-brand-700' => $version?->id === $v->id, 'bg-white text-stone-700 ring-stone-200 hover:bg-stone-50' => $version?->id !== $v->id])>
                {{ fa_num($v->version) }} · {{ $v->status->label() }}
            </a>
        @endforeach
    </div>

    @if ($version === null || ! $version->isDraft())
        <x-ui.card class="mb-5">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <p class="text-sm leading-7 text-stone-600">
                    @if ($version)
                        نسخهٔ {{ fa_num($version->version) }} ({{ $version->status->label() }}{{ $version->published_at ? '، '.fa_date($version->published_at, 'j F Y') : '' }}) فقط‌خواندنی است تا پاسخ‌ها و نتیجه‌های گذشته معنای خود را حفظ کنند.
                        @if ($version->change_summary)<br><span class="text-stone-500">خلاصهٔ تغییرات: {{ $version->change_summary }}</span>@endif
                    @else
                        این پرسشنامه هنوز نسخه‌ای ندارد.
                    @endif
                </p>
                <x-ui.button wire:click="createDraft" target="createDraft" size="sm" icon="plus">ساخت پیش‌نویس تازه</x-ui.button>
            </div>
        </x-ui.card>
    @else
        <x-ui.card class="mb-5 border-gold-200">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <p class="text-sm text-stone-700">در حال ویرایش <strong>پیش‌نویس نسخهٔ {{ fa_num($version->version) }}</strong>. تغییرها تا انتشار به اعضا نمایش داده نمی‌شوند.</p>
                <div class="flex flex-wrap gap-2">
                    <x-ui.button wire:click="newQuestion" size="sm" icon="plus">پرسش تازه</x-ui.button>
                    @can('questionnaires.publish')
                        <x-ui.button wire:click="$set('showPublish', true)" size="sm" variant="gold" icon="check">انتشار</x-ui.button>
                    @endcan
                    <x-ui.button wire:click="discardDraft" wire:confirm="پیش‌نویس و تغییرهای منتشرنشدهٔ آن کنار گذاشته شود؟" size="sm" variant="ghost">کنار گذاشتن پیش‌نویس</x-ui.button>
                </div>
            </div>
            <form wire:submit="attachExisting" class="mt-3 flex flex-wrap items-end gap-2 border-t border-stone-100 pt-3">
                <x-ui.input name="attachKey" label="افزودن پرسشی که در بانک هست (با کلید)" ltr placeholder="children.count" class="w-72"/>
                <x-ui.button type="submit" size="sm" variant="secondary">افزودن</x-ui.button>
            </form>
            @if ($problems !== [])
                <x-ui.alert tone="warning" title="پیش از انتشار باید برطرف شود" class="mt-4">
                    <ul class="list-inside list-disc">@foreach ($problems as $p)<li>{{ $p }}</li>@endforeach</ul>
                </x-ui.alert>
            @endif
        </x-ui.card>
    @endif

    <x-ui.card padding="p-0">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-stone-50 text-right text-xs text-stone-500">
                    <tr><th class="px-4 py-3">#</th><th class="px-4 py-3">پرسش</th><th class="px-4 py-3">نوع</th><th class="px-4 py-3">حوزه / زیرحوزه</th><th class="px-4 py-3">تطبیق</th><th class="px-4 py-3">ویژگی‌ها</th><th class="px-4 py-3"></th></tr>
                </thead>
                <tbody class="divide-y divide-stone-100">
                    @forelse ($items as $i => $item)
                        @php $qv = $item->questionVersion; @endphp
                        <tr wire:key="item-{{ $item->id }}" class="align-top">
                            <td class="px-4 py-3 text-stone-500">{{ fa_num($i + 1) }}</td>
                            <td class="max-w-md px-4 py-3">
                                <p class="font-semibold leading-7 text-stone-900">{{ $qv->title }}</p>
                                <p class="text-xs text-stone-500"><span dir="ltr">{{ $qv->question->key }}</span> · نسخهٔ {{ fa_num($qv->version) }}@if ($frozen[$qv->id] ?? false) · منتشرشده (ویرایش، نسخهٔ تازه می‌سازد)@endif</p>
                            </td>
                            <td class="px-4 py-3 text-stone-600">{{ $qv->type->label() }}</td>
                            <td class="px-4 py-3 text-stone-600">{{ $qv->question->domain?->title ?? '—' }}<br><span class="text-xs text-stone-400">{{ $item->subdomain?->title }}</span></td>
                            <td class="px-4 py-3 text-xs text-stone-600">
                                @if ($qv->affects_score)
                                    {{ $qv->matching_strategy->label() }} · وزن {{ fa_num($qv->weight) }}
                                    @foreach ($qv->rules as $r)<br>{{ $r->method->label() }} ({{ $r->left_facet }}→{{ $r->right_question_key ? $r->right_question_key.':' : '' }}{{ $r->right_facet }})@endforeach
                                @else
                                    <span class="text-stone-400">بدون محاسبه</span>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex flex-wrap gap-1">
                                    @if ($item->isRequired())<x-ui.badge tone="danger">الزامی</x-ui.badge>@endif
                                    @if ($qv->dealbreaker_allowed)<x-ui.badge tone="warning">غیرقابل‌مذاکره مجاز</x-ui.badge>@endif
                                    @if ($qv->sensitivity->value === 'high')<x-ui.badge>حساس</x-ui.badge>@endif
                                    @if ($conditionCounts[$qv->id] ?? false)<x-ui.badge tone="brand">شرطی</x-ui.badge>@endif
                                    <x-ui.badge>{{ $qv->visibility->label() }}</x-ui.badge>
                                </div>
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 text-left text-xs">
                                @if ($version?->isDraft())
                                    <button type="button" wire:click="moveItem({{ $item->id }}, -1)" class="rounded p-1 text-stone-500 hover:bg-stone-100" aria-label="بالاتر">▲</button>
                                    <button type="button" wire:click="moveItem({{ $item->id }}, 1)" class="rounded p-1 text-stone-500 hover:bg-stone-100" aria-label="پایین‌تر">▼</button>
                                    <button type="button" wire:click="editQuestion({{ $qv->id }})" class="font-semibold text-brand-700 hover:underline">ویرایش</button>
                                    <button type="button" wire:click="editConditions({{ $qv->id }})" class="font-semibold text-brand-700 hover:underline">شرط نمایش</button>
                                    <button type="button" wire:click="removeItem({{ $item->id }})" wire:confirm="این پرسش از پیش‌نویس برداشته شود؟" class="text-stone-500 hover:text-red-700 hover:underline">برداشتن</button>
                                @else
                                    <button type="button" wire:click="editQuestion({{ $qv->id }})" class="text-stone-500 hover:underline">جزئیات</button>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="px-4 py-8 text-center text-stone-500">پرسشی در این نسخه نیست.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-ui.card>

    {{-- Availability to members --}}
    <x-ui.card title="دسترسی اعضا" description="نسخهٔ منتشرشده و فعال در «پرسشنامه‌های من» اعضا نمایش داده می‌شود. بدون هیچ قاعده‌ای، همهٔ اعضا آن را می‌بینند؛ با افزودن قاعده، فقط مخاطبان آن قاعده‌ها." class="mt-5" id="availability">
        @if ($questionnaire->isBasic())
            <p class="text-sm leading-7 text-stone-600">پرسشنامهٔ پایه همیشه برای همهٔ اعضا فعال و الزامی است، چون ارسال درخواست آشنایی به آن وابسته است.</p>
        @else
            <div class="mb-4 flex flex-wrap items-center gap-2 text-sm">
                <span class="text-stone-500">وضعیت فعلی:</span>
                @if (! $questionnaire->is_active)<x-ui.badge tone="danger">غیرفعال؛ به هیچ عضوی نمایش داده نمی‌شود</x-ui.badge>
                @elseif ($assignments->isEmpty())<x-ui.badge tone="success">همهٔ اعضا</x-ui.badge>
                @else<x-ui.badge tone="brand">فقط مخاطبان قاعده‌های زیر</x-ui.badge>@endif
                @if (! $versions->contains(fn ($v) => $v->status->value === 'published'))<x-ui.badge tone="warning">هنوز منتشر نشده</x-ui.badge>@endif
            </div>
            @if ($assignments->isNotEmpty())
                <ul class="mb-4 divide-y divide-stone-100 rounded-xl border border-stone-200 text-sm">
                    @foreach ($assignments as $a)
                        <li class="flex flex-wrap items-center justify-between gap-2 px-4 py-2.5" wire:key="assign-{{ $a->id }}" data-assignment>
                            <span class="flex flex-wrap items-center gap-2">
                                <span class="font-semibold text-stone-800">{{ $audiences[$a->audience] ?? $a->audience }}@if ($a->audience === 'manual' && $a->user): {{ $a->user->fullName() }} <span dir="ltr" class="text-xs text-stone-500">{{ mask_mobile($a->user->mobile) }}</span>@endif</span>
                                @if ($a->is_required)<x-ui.badge tone="danger">الزامی</x-ui.badge>@endif
                                @if ($a->available_from || $a->available_until)
                                    <span class="text-xs text-stone-500">{{ $a->available_from ? 'از '.fa_date($a->available_from) : '' }} {{ $a->available_until ? 'تا '.fa_date($a->available_until) : '' }}</span>
                                @endif
                                @unless ($a->isOpen())<x-ui.badge tone="neutral">خارج از بازهٔ زمانی</x-ui.badge>@endunless
                            </span>
                            <button type="button" wire:click="removeAssignment({{ $a->id }})" wire:confirm="این قاعدهٔ دسترسی حذف شود؟" class="text-xs font-semibold text-red-600 hover:underline">حذف</button>
                        </li>
                    @endforeach
                </ul>
            @endif
            <form wire:submit="addAssignment" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-5 lg:items-end">
                <x-ui.select name="assign.audience" label="مخاطب" :options="$audiences" :placeholder="null" live/>
                @if (($assign['audience'] ?? '') === 'manual')
                    <x-ui.input name="assign.member" label="شماره موبایل عضو" ltr/>
                @endif
                <x-ui.input name="assign.from" label="از تاریخ (اختیاری)" ltr placeholder="1405/01/01"/>
                <x-ui.input name="assign.until" label="تا تاریخ (اختیاری)" ltr placeholder="1405/12/29"/>
                <label class="flex items-center gap-2 text-sm font-semibold text-stone-700 lg:pb-2.5"><input type="checkbox" wire:model="assign.required" class="size-4 rounded border-stone-300 text-brand-700">الزامی برای این مخاطب</label>
                <x-ui.button type="submit" size="sm" variant="secondary" icon="plus" target="addAssignment" class="lg:col-span-5 lg:justify-self-start">افزودن قاعدهٔ دسترسی</x-ui.button>
            </form>
        @endif
    </x-ui.card>

    {{-- Question editor --}}
    <x-ui.modal model="showQuestion" :title="$editingQuestionId ? 'ویرایش پرسش' : 'پرسش تازه'" max-width="max-w-4xl">
        @if ($showQuestion)
            @php $readOnly = ! ($version?->isDraft()); @endphp
            <form wire:submit="saveQuestion" id="question-form" class="space-y-5" novalidate>
                <fieldset @disabled($readOnly) class="space-y-5">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <x-ui.input name="q.key" label="کلید یکتا" ltr :disabled="(bool) $editingQuestionId" hint="مثلاً finance.saving_style؛ پس از ساخت تغییر نمی‌کند."/>
                        <x-ui.select name="q.type" label="نوع پرسش" live :options="collect($types)->mapWithKeys(fn ($t) => [$t->value => $t->label()])->all()" :placeholder="null"/>
                        <x-ui.select name="q.domain_id" label="حوزه" live placeholder="بدون حوزه" :options="$domains->pluck('title', 'id')->all()"/>
                        <x-ui.select name="q.subdomain_id" label="زیرحوزه" placeholder="—" :options="optional($domains->firstWhere('id', (int) ($q['domain_id'] ?? 0)))->subdomains?->pluck('title', 'id')->all() ?? []"/>
                    </div>
                    <x-ui.textarea name="q.title" label="متن پرسش" rows="2" maxlength="400"/>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <x-ui.input name="q.topic" label="موضوع کوتاه (برای توضیح‌های هم‌خوانی)" hint="مثلاً «مدیریت درآمد خانواده»"/>
                        <x-ui.input name="q.complementary" label="پرسش مکمل (کلید، اختیاری)" ltr/>
                    </div>
                    <x-ui.textarea name="q.purpose" label="چرا این را می‌پرسیم؟ (به اعضا نشان داده می‌شود)" rows="2" maxlength="400"/>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <x-ui.textarea name="q.description" label="توضیح (اختیاری)" rows="2" maxlength="600"/>
                        <x-ui.textarea name="q.example" label="مثال (اختیاری)" rows="2" maxlength="400"/>
                    </div>

                    <div>
                        <p class="mb-2 text-sm font-semibold text-stone-700">بخش‌های پاسخ</p>
                        <div class="flex flex-wrap gap-2">
                            @foreach ($facets as $f)
                                <label class="flex items-center gap-2 rounded-lg border border-stone-200 px-2.5 py-1.5 text-xs"><input type="checkbox" wire:model.live="q.facets" value="{{ $f->value }}" class="size-4 rounded border-stone-300">{{ $f->label() }}</label>
                            @endforeach
                        </div>
                        @error('q.facets')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                    </div>
                    <div class="grid gap-4 sm:grid-cols-4">
                        <x-ui.select name="q.primary" label="بخش اصلی" :placeholder="null" :options="collect(\App\Modules\Questionnaires\Enums\Facet::VALUE_FACETS)->filter(fn ($f) => in_array($f, $q['facets'] ?? [], true))->mapWithKeys(fn ($f) => [$f => \App\Modules\Questionnaires\Enums\Facet::from($f)->label()])->all()"/>
                        <x-ui.input name="q.label_self" label="عنوان بخش «خودتان»"/>
                        <x-ui.input name="q.label_preference" label="عنوان بخش «ترجیح»"/>
                        <x-ui.input name="q.label_expectation" label="عنوان بخش «انتظار از همسر»"/>
                    </div>
                    <div class="grid gap-4 sm:grid-cols-4">
                        <x-ui.input name="q.min" label="کمینه" type="number" ltr/>
                        <x-ui.input name="q.max" label="بیشینه" type="number" ltr/>
                        <x-ui.input name="q.step" label="گام" type="number" ltr/>
                        <x-ui.input name="q.unit" label="واحد"/>
                        <x-ui.input name="q.min_label" label="برچسب کمینهٔ طیف"/>
                        <x-ui.input name="q.max_label" label="برچسب بیشینهٔ طیف"/>
                        <x-ui.input name="q.max_choices" label="حداکثر انتخاب" type="number" ltr/>
                    </div>
                    <div class="grid gap-4 sm:grid-cols-4">
                        <x-ui.select name="q.sensitivity" label="حساسیت" :placeholder="null" :options="collect($sensitivities)->mapWithKeys(fn ($s) => [$s->value => $s->label()])->all()"/>
                        <x-ui.select name="q.visibility" label="دیده شدن پاسخ" :placeholder="null" :options="collect($visibilities)->mapWithKeys(fn ($s) => [$s->value => $s->label()])->all()"/>
                        <x-ui.select name="q.importance" label="اهمیت پیش‌فرض" :placeholder="null" :options="[1 => 'کم‌اهمیت', 2 => 'مهم', 3 => 'خیلی مهم']"/>
                        <x-ui.select name="q.weight" label="وزن (۱ تا ۵)" :placeholder="null" :options="[1 => '۱', 2 => '۲', 3 => '۳', 4 => '۴', 5 => '۵']"/>
                    </div>
                    <div class="flex flex-wrap gap-5 text-sm">
                        <label class="flex items-center gap-2"><input type="checkbox" wire:model="q.required" class="size-4 rounded border-stone-300">الزامی</label>
                        <label class="flex items-center gap-2"><input type="checkbox" wire:model="q.dealbreaker" class="size-4 rounded border-stone-300">عضو بتواند «غیرقابل‌مذاکره» علامت بزند (فقط با قاعدهٔ «شرط و انتظار» و در حوزهٔ مجاز)</label>
                    </div>

                    @if (\App\Modules\Questionnaires\Enums\QuestionType::tryFrom($q['type'] ?? '')?->hasOptions())
                        <div>
                            <div class="mb-2 flex items-center justify-between"><p class="text-sm font-semibold text-stone-700">گزینه‌ها</p><button type="button" wire:click="addOption" class="text-xs font-semibold text-brand-700">+ گزینه</button></div>
                            <div class="space-y-2">
                                @foreach ($options as $i => $o)
                                    <div class="grid grid-cols-12 gap-2" wire:key="opt-{{ $i }}">
                                        <input wire:model="options.{{ $i }}.value" class="field col-span-3" dir="ltr" placeholder="value" aria-label="کلید گزینه">
                                        <input wire:model="options.{{ $i }}.label" class="field col-span-6" placeholder="متن گزینه" aria-label="متن گزینه">
                                        <input wire:model="options.{{ $i }}.ordinal" class="field col-span-2" dir="ltr" placeholder="ترتیب" aria-label="جایگاه روی طیف">
                                        <button type="button" wire:click="removeOption({{ $i }})" class="col-span-1 text-stone-400 hover:text-red-600" aria-label="حذف گزینه">✕</button>
                                        @error("options.$i.value")<p class="col-span-12 text-xs text-red-600">{{ $message }}</p>@enderror
                                        @error("options.$i.label")<p class="col-span-12 text-xs text-red-600">{{ $message }}</p>@enderror
                                    </div>
                                @endforeach
                            </div>
                            @error('options')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                            <p class="mt-1 text-xs text-stone-500">کلید گزینه پس از پاسخ دادن اعضا نباید تغییر کند؛ تغییر کلیدها پاسخ‌های قبلی را به «نیاز به تأیید دوباره» می‌برد.</p>
                        </div>
                    @endif

                    <div>
                        <div class="mb-2 flex items-center justify-between"><p class="text-sm font-semibold text-stone-700">قاعده‌های تطبیق</p><button type="button" wire:click="addRule" class="text-xs font-semibold text-brand-700">+ قاعده</button></div>
                        @error('rules')<p class="mb-2 text-sm text-red-600">{{ $message }}</p>@enderror
                        <div class="space-y-3">
                            @forelse ($rules as $i => $r)
                                <div class="grid gap-2 rounded-xl border border-stone-200 p-3 sm:grid-cols-4" wire:key="rule-{{ $i }}">
                                    <select wire:model="rules.{{ $i }}.strategy" class="field" aria-label="راهبرد">@foreach ($strategies as $s)@if ($s->value !== 'none')<option value="{{ $s->value }}">{{ $s->label() }}</option>@endif @endforeach</select>
                                    <select wire:model="rules.{{ $i }}.method" class="field" aria-label="روش">@foreach ($methods as $m)<option value="{{ $m->value }}">{{ $m->label() }}</option>@endforeach</select>
                                    <select wire:model="rules.{{ $i }}.left" class="field" aria-label="بخش عضو">@foreach (\App\Modules\Questionnaires\Enums\Facet::VALUE_FACETS as $f)<option value="{{ $f }}">عضو: {{ \App\Modules\Questionnaires\Enums\Facet::from($f)->label() }}</option>@endforeach</select>
                                    <select wire:model="rules.{{ $i }}.right" class="field" aria-label="بخش طرف مقابل">@foreach (\App\Modules\Questionnaires\Enums\Facet::VALUE_FACETS as $f)<option value="{{ $f }}">طرف مقابل: {{ \App\Modules\Questionnaires\Enums\Facet::from($f)->label() }}</option>@endforeach</select>
                                    <input wire:model="rules.{{ $i }}.right_key" class="field" dir="ltr" placeholder="پرسش طرف مقابل (اختیاری)" aria-label="پرسش طرف مقابل">
                                    <input wire:model="rules.{{ $i }}.params" class="field sm:col-span-2" dir="ltr" placeholder='{"tolerance": 1} یا {"cells": {"a|b": 0.5}}' aria-label="پارامترها">
                                    <div class="flex items-center gap-2">
                                        <select wire:model="rules.{{ $i }}.combine" class="field" aria-label="ترکیب دو جهت"><option value="mean">میانگین دو جهت</option><option value="min">کمینهٔ دو جهت</option></select>
                                        <input wire:model="rules.{{ $i }}.share" class="field w-20" dir="ltr" aria-label="سهم">
                                        <button type="button" wire:click="removeRule({{ $i }})" class="text-stone-400 hover:text-red-600" aria-label="حذف قاعده">✕</button>
                                    </div>
                                    @foreach (['strategy', 'method', 'right_key', 'params', 'share'] as $part)@error("rules.$i.$part")<p class="text-xs text-red-600 sm:col-span-4">{{ $message }}</p>@enderror @endforeach
                                </div>
                            @empty
                                <p class="text-sm text-stone-500">بدون قاعده، این پرسش در امتیاز هم‌خوانی اثری ندارد.</p>
                            @endforelse
                        </div>
                        <p class="mt-2 text-xs leading-6 text-stone-500">جهت‌ها: «عضو» پاسخ هر نفر است و «طرف مقابل» پاسخ دیگری؛ هر قاعده در هر دو جهت سنجیده می‌شود. پاسخ‌های گم‌شده هرگز هم‌خوان حساب نمی‌شوند.</p>
                    </div>
                </fieldset>
            </form>
        @endif
        <x-slot:footer>
            <x-ui.button variant="secondary" x-on:click="open = false">بستن</x-ui.button>
            @if ($version?->isDraft())<x-ui.button type="submit" form="question-form" target="saveQuestion">ذخیره در پیش‌نویس</x-ui.button>@endif
        </x-slot:footer>
    </x-ui.modal>

    {{-- Conditions --}}
    <x-ui.modal model="showConditions" title="شرط نمایش پرسش" max-width="max-w-3xl">
        <p class="mb-3 text-sm leading-7 text-stone-600">پرسش فقط وقتی نمایش داده می‌شود که شرط‌ها برقرار باشد. شرط‌های یک «گروه» همه باید برقرار باشند؛ برقراری یکی از گروه‌ها کافی است. مقدارهای چندتایی را با ویرگول جدا کنید.</p>
        <div class="space-y-2">
            @foreach ($conditions as $i => $c)
                <div class="grid grid-cols-12 gap-2" wire:key="cond-{{ $i }}">
                    <input wire:model="conditions.{{ $i }}.group" class="field col-span-1" dir="ltr" aria-label="گروه">
                    <input wire:model="conditions.{{ $i }}.key" class="field col-span-4" dir="ltr" placeholder="children.want" aria-label="پرسش">
                    <select wire:model="conditions.{{ $i }}.facet" class="field col-span-2" aria-label="بخش">@foreach (\App\Modules\Questionnaires\Enums\Facet::VALUE_FACETS as $f)<option value="{{ $f }}">{{ \App\Modules\Questionnaires\Enums\Facet::from($f)->label() }}</option>@endforeach</select>
                    <select wire:model="conditions.{{ $i }}.operator" class="field col-span-2" aria-label="شرط">@foreach ($operators as $op => $label)<option value="{{ $op }}">{{ $label }}</option>@endforeach</select>
                    <input wire:model="conditions.{{ $i }}.value" class="field col-span-2" dir="ltr" placeholder="yes,probably" aria-label="مقدار">
                    <button type="button" wire:click="removeCondition({{ $i }})" class="col-span-1 text-stone-400 hover:text-red-600" aria-label="حذف">✕</button>
                    @error("conditions.$i.key")<p class="col-span-12 text-xs text-red-600">{{ $message }}</p>@enderror
                </div>
            @endforeach
        </div>
        <button type="button" wire:click="addCondition" class="mt-3 text-sm font-semibold text-brand-700">+ شرط</button>
        <x-slot:footer>
            <x-ui.button variant="secondary" x-on:click="open = false">انصراف</x-ui.button>
            <x-ui.button wire:click="saveConditions" target="saveConditions">ذخیره شرط‌ها</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>

    {{-- Publish --}}
    <x-ui.modal model="showPublish" title="انتشار پیش‌نویس">
        <p class="text-sm leading-7 text-stone-600">با انتشار، این نسخه به اعضا نمایش داده می‌شود و نسخهٔ فعلی بایگانی می‌شود. نسخهٔ منتشرشده دیگر قابل ویرایش نیست. پاسخ‌هایی که معنایشان تغییر کرده باشد، از اعضا برای تأیید دوباره خواسته می‌شود.</p>
        @if ($problems !== [])
            <x-ui.alert tone="danger" class="mt-3"><ul class="list-inside list-disc">@foreach ($problems as $p)<li>{{ $p }}</li>@endforeach</ul></x-ui.alert>
        @endif
        <x-ui.textarea name="publishSummary" label="خلاصهٔ تغییرات (برای سابقه)" rows="3" maxlength="500" class="mt-4"/>
        <x-slot:footer>
            <x-ui.button variant="secondary" x-on:click="open = false">انصراف</x-ui.button>
            <x-ui.button wire:click="publish" target="publish" variant="gold" :disabled="$problems !== []">انتشار</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>
</div>
