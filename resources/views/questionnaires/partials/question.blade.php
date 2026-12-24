@php
    /** @var array $item */
    $v = $item['version'];
    $slot = $item['slot'];
    $base = 'answers.'.$slot;
    $form = $answers[$slot] ?? [];
    $type = $v->type->value;
    $options = $v->optionMap();
    $valueFacets = $v->valueFacets();
    $skipped = ($form['undecided'] ?? false) || ($form['declined'] ?? false);
    $chip = 'cursor-pointer rounded-xl border border-stone-300 bg-white px-3.5 py-2 text-sm leading-6 transition has-[:checked]:border-brand-600 has-[:checked]:bg-brand-50 has-[:checked]:font-semibold has-[:checked]:text-brand-800 has-[:disabled]:cursor-not-allowed has-[:disabled]:opacity-50';
    $seg = 'cursor-pointer rounded-lg border border-stone-300 bg-white px-3 py-1.5 text-xs font-semibold text-stone-600 transition has-[:checked]:border-brand-600 has-[:checked]:bg-brand-700 has-[:checked]:text-white';
@endphp
<section class="rounded-(--radius-card) border bg-white p-5 shadow-sm sm:p-6 {{ $item['reconfirm'] ? 'border-gold-300' : 'border-stone-200' }}" wire:key="q-{{ $slot }}" aria-labelledby="t-{{ $slot }}">
    <div class="flex flex-wrap items-start justify-between gap-2">
        <h3 id="t-{{ $slot }}" class="max-w-3xl font-semibold leading-8 text-stone-900">{{ $v->title }}</h3>
        <div class="flex flex-wrap gap-1.5">
            @if ($item['required'])<x-ui.badge tone="danger">الزامی</x-ui.badge>@endif
            @if ($v->sensitivity->value === 'high')<x-ui.badge tone="neutral"><x-ui.icon name="lock" class="size-3.5"/>حساس</x-ui.badge>@endif
            @if ($v->visibility->value === 'public')<x-ui.badge>نمایش در پروفایل</x-ui.badge>@endif
        </div>
    </div>
    @if ($v->description)<p class="mt-1 text-sm leading-7 text-stone-500">{{ branded_text($v->description) }}</p>@endif
    @if ($v->example_text)<p class="mt-1 text-sm text-stone-500">مثال: {{ $v->example_text }}</p>@endif
    @if ($v->purpose_text)
        <details class="mt-2 text-sm text-stone-600">
            <summary class="cursor-pointer font-semibold text-brand-700">چرا این را می‌پرسیم؟</summary>
            <p class="mt-1 leading-7">{{ $v->purpose_text }}</p>
        </details>
    @endif

    @if ($item['reconfirm'])
        <x-ui.alert tone="warning" class="mt-3">
            این پرسش پس از پاسخ شما تغییر کرده است. پاسخ را بررسی و تأیید کنید تا دوباره در محاسبهٔ هم‌خوانی به کار رود.
            <x-ui.button wire:click="confirmAnswer('{{ $slot }}')" target="confirmAnswer" size="sm" variant="secondary" class="mt-2">تأیید پاسخ</x-ui.button>
        </x-ui.alert>
    @endif

    @if ($item['needs_consent'])
        <div class="mt-4 rounded-xl border border-stone-200 bg-stone-50 p-4 text-sm leading-7 text-stone-700">
            <p>این پرسش حساس است. پاسخ آن رمزنگاری‌شده نگهداری می‌شود، به هیچ‌کس نشان داده نمی‌شود و فقط در محاسبهٔ هم‌خوانی به کار می‌رود. پاسخ دادن اختیاری است.</p>
            <x-ui.button wire:click="grantConsent({{ $item['domain']->id }})" target="grantConsent" size="sm" class="mt-2">موافقم و پاسخ می‌دهم</x-ui.button>
        </div>
    @else
        <div class="mt-4 space-y-4">
            @foreach ($valueFacets as $facetEnum)
                @php $f = $facetEnum->value; $field = $base.'.'.$f; $isExpectation = $f === 'expectation'; @endphp
                <fieldset @class(['space-y-2 rounded-xl border p-3 sm:p-4', 'border-brand-100 bg-brand-50/40' => $isExpectation, 'border-stone-100 bg-sand-50' => ! $isExpectation]) @if ($skipped) disabled @endif data-facet-group="{{ $isExpectation ? 'expectation' : 'self' }}">
                    <legend class="sr-only">{{ $isExpectation ? 'انتظارات من از همسر آینده' : 'اطلاعات مربوط به خودم' }}</legend>
                    <p @class(['text-xs font-bold', 'text-brand-700' => $isExpectation, 'text-stone-500' => ! $isExpectation]) aria-hidden="true">{{ $isExpectation ? 'انتظارات من از همسر آینده' : 'اطلاعات مربوط به خودم' }}</p>
                    @if (count($valueFacets) > 1 || ($v->facet_labels[$f] ?? false))
                        <p class="text-sm font-semibold text-stone-700">{{ $v->facetPrompt($facetEnum) }}</p>
                    @endif

                    @if ($isExpectation && ($v->type->hasOptions() || $type === 'boolean'))
                        <div class="flex flex-wrap gap-2">
                            @foreach ($type === 'boolean' ? ['1' => 'بله', '0' => 'خیر'] : $options as $value => $label)
                                <label class="{{ $chip }} flex items-center gap-2"><input type="checkbox" wire:model.live="{{ $field }}" value="{{ $value }}" class="size-4 rounded border-stone-300 text-brand-700">{{ $label }}</label>
                            @endforeach
                        </div>
                    @elseif ($isExpectation || $type === 'range')
                        <div class="flex flex-wrap items-center gap-2 text-sm text-stone-600">
                            از <input type="number" wire:model.blur="{{ $field }}.min" class="field w-28" dir="ltr" @if ($v->min !== null) min="{{ $v->min }}" @endif @if ($v->max !== null) max="{{ $v->max }}" @endif aria-label="{{ $v->title }} — از">
                            تا <input type="number" wire:model.blur="{{ $field }}.max" class="field w-28" dir="ltr" @if ($v->min !== null) min="{{ $v->min }}" @endif @if ($v->max !== null) max="{{ $v->max }}" @endif aria-label="{{ $v->title }} — تا">
                            @if ($v->unit)<span>{{ $v->unit }}</span>@endif
                        </div>
                        @if ($type === 'scale' && $v->min_label)<p class="text-xs text-stone-500">{{ fa_num($v->min) }} = {{ $v->min_label }} · {{ fa_num($v->max) }} = {{ $v->max_label }}</p>@endif
                    @else
                        @switch($type)
                            @case('single') @case('scenario')
                                <div class="flex flex-col gap-2 sm:flex-row sm:flex-wrap" role="radiogroup" aria-labelledby="t-{{ $slot }}">
                                    @foreach ($options as $value => $label)
                                        <label class="{{ $chip }}"><input type="radio" wire:model.live="{{ $field }}" value="{{ $value }}" class="sr-only">{{ $label }}</label>
                                    @endforeach
                                </div>
                                @break
                            @case('select')
                                <select wire:model.live="{{ $field }}" class="field sm:max-w-sm" aria-labelledby="t-{{ $slot }}">
                                    <option value="">انتخاب کنید</option>
                                    @foreach ($options as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                                </select>
                                @break
                            @case('multiple')
                                <div class="flex flex-wrap gap-2" role="group" aria-labelledby="t-{{ $slot }}">
                                    @foreach ($options as $value => $label)
                                        <label class="{{ $chip }} flex items-center gap-2"><input type="checkbox" wire:model.live="{{ $field }}" value="{{ $value }}" class="size-4 rounded border-stone-300 text-brand-700">{{ $label }}</label>
                                    @endforeach
                                </div>
                                @if ($v->max_choices)<p class="text-xs text-stone-500">حداکثر {{ fa_num($v->max_choices) }} مورد</p>@endif
                                @break
                            @case('boolean')
                                <div class="flex gap-2" role="radiogroup" aria-labelledby="t-{{ $slot }}">
                                    @foreach (['1' => 'بله', '0' => 'خیر'] as $value => $label)
                                        <label class="{{ $chip }} px-5"><input type="radio" wire:model.live="{{ $field }}" value="{{ $value }}" class="sr-only">{{ $label }}</label>
                                    @endforeach
                                </div>
                                @break
                            @case('scale')
                                <div>
                                    <div class="flex flex-wrap gap-2" role="radiogroup" aria-labelledby="t-{{ $slot }}">
                                        @for ($n = $v->min; $n <= $v->max; $n++)
                                            <label class="{{ $chip }} min-w-11 text-center"><input type="radio" wire:model.live="{{ $field }}" value="{{ $n }}" class="sr-only">{{ fa_num($n) }}</label>
                                        @endfor
                                    </div>
                                    <div class="mt-1.5 flex justify-between gap-4 text-xs text-stone-500 sm:max-w-md"><span>{{ fa_num($v->min) }}: {{ $v->min_label }}</span><span>{{ fa_num($v->max) }}: {{ $v->max_label }}</span></div>
                                </div>
                                @break
                            @case('number')
                                <div class="flex items-center gap-2">
                                    <input type="number" wire:model.blur="{{ $field }}" class="field w-32" dir="ltr" @if ($v->min !== null) min="{{ $v->min }}" @endif @if ($v->max !== null) max="{{ $v->max }}" @endif @if ($v->step) step="{{ $v->step }}" @endif aria-labelledby="t-{{ $slot }}">
                                    @if ($v->unit)<span class="text-sm text-stone-500">{{ $v->unit }}</span>@endif
                                </div>
                                @break
                            @case('date')
                                <input type="text" wire:model.blur="{{ $field }}" class="field w-44" dir="ltr" placeholder="۱۴۰۲/۰۶/۱۵" inputmode="numeric" aria-labelledby="t-{{ $slot }}">
                                @break
                            @case('ranking')
                                <ol class="space-y-1.5 sm:max-w-md">
                                    @foreach ((array) ($form[$f] ?? []) as $i => $value)
                                        <li class="flex items-center justify-between gap-2 rounded-xl border border-stone-200 bg-stone-50 px-3 py-2 text-sm" wire:key="rank-{{ $slot }}-{{ $value }}">
                                            <span><span class="font-bold text-brand-700">{{ fa_num($i + 1) }}.</span> {{ $options[$value] ?? $value }}</span>
                                            <span class="flex gap-1">
                                                <button type="button" wire:click="moveRank('{{ $slot }}', {{ $i }}, -1)" class="rounded-lg p-1 text-stone-500 hover:bg-white disabled:opacity-30" @disabled($i === 0) aria-label="بالاتر">▲</button>
                                                <button type="button" wire:click="moveRank('{{ $slot }}', {{ $i }}, 1)" class="rounded-lg p-1 text-stone-500 hover:bg-white disabled:opacity-30" @disabled($i === count($form[$f]) - 1) aria-label="پایین‌تر">▼</button>
                                            </span>
                                        </li>
                                    @endforeach
                                </ol>
                                @if (! $item['stored'])
                                    <x-ui.button wire:click="saveQuestion('{{ $slot }}')" target="saveQuestion" size="sm" variant="secondary">همین ترتیب را ثبت کن</x-ui.button>
                                @endif
                                @break
                            @case('longtext')
                                <textarea wire:model.blur="{{ $field }}" rows="3" maxlength="2000" class="field" aria-labelledby="t-{{ $slot }}"></textarea>
                                @break
                            @default
                                <input type="text" wire:model.blur="{{ $field }}" maxlength="500" class="field sm:max-w-md" aria-labelledby="t-{{ $slot }}">
                        @endswitch
                    @endif
                    @error($field)<p class="flex items-start gap-1.5 text-sm text-red-600"><x-ui.icon name="warning" class="mt-0.5 size-4 shrink-0"/>{{ $message }}</p>@enderror
                    @error($field.'.*')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
                </fieldset>
            @endforeach

            @if ($v->hasFacet('importance'))
                @php $importance = (string) ($form['importance'] ?? ''); $levels = \App\Modules\Questionnaires\Enums\Facet::importanceLevels($item['dealbreaker']); @endphp
                <div class="space-y-1.5">
                    <p class="text-sm font-semibold text-stone-700">{{ $v->facetPrompt(\App\Modules\Questionnaires\Enums\Facet::Importance) }}</p>
                    <div class="flex flex-wrap gap-1.5" role="radiogroup">
                        @foreach ($levels as $value => $label)
                            <label class="{{ $seg }}"><input type="radio" wire:model.live="{{ $base }}.importance" value="{{ $value }}" class="sr-only">{{ $label }}</label>
                        @endforeach
                    </div>
                    @if ($importance === '4')
                        <p class="rounded-lg bg-gold-50 p-2.5 text-xs leading-6 text-gold-900">
                            <strong>غیرقابل‌مذاکره:</strong> با این انتخاب، کسانی که پاسخشان با انتظار شما در این پرسش هم‌خوان نیست به شما پیشنهاد نمی‌شوند و شما هم به آن‌ها پیشنهاد نمی‌شوید. اگر کسی به این پرسش پاسخ نداده باشد، حذف نمی‌شود.
                        </p>
                    @endif
                    @error($base.'.importance')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
                </div>
            @endif
            @foreach (['flexibility' => \App\Modules\Questionnaires\Enums\Facet::flexibilityLevels(), 'confidence' => \App\Modules\Questionnaires\Enums\Facet::confidenceLevels()] as $meta => $levels)
                @if ($v->hasFacet($meta))
                    <div class="space-y-1.5">
                        <p class="text-sm font-semibold text-stone-700">{{ $v->facetPrompt(\App\Modules\Questionnaires\Enums\Facet::from($meta)) }}</p>
                        <div class="flex flex-wrap gap-1.5" role="radiogroup">
                            @foreach ($levels as $value => $label)
                                <label class="{{ $seg }}"><input type="radio" wire:model.live="{{ $base }}.{{ $meta }}" value="{{ $value }}" class="sr-only">{{ $label }}</label>
                            @endforeach
                        </div>
                    </div>
                @endif
            @endforeach

            @if ($v->hasFacet('undecided') || $v->hasFacet('declined'))
                <div class="flex flex-wrap gap-4 text-sm text-stone-600">
                    @if ($v->hasFacet('undecided'))
                        <label class="flex items-center gap-2"><input type="checkbox" wire:model.live="{{ $base }}.undecided" class="size-4 rounded border-stone-300 text-brand-700">هنوز تصمیم نگرفته‌ام</label>
                    @endif
                    @if ($v->hasFacet('declined'))
                        <label class="flex items-center gap-2"><input type="checkbox" wire:model.live="{{ $base }}.declined" class="size-4 rounded border-stone-300 text-brand-700">ترجیح می‌دهم پاسخ ندهم</label>
                    @endif
                </div>
            @endif

            @if ($v->hasFacet('explanation'))
                <label class="block text-sm">
                    <span class="font-semibold text-stone-700">{{ $v->facetPrompt(\App\Modules\Questionnaires\Enums\Facet::Explanation) }}</span>
                    <textarea wire:model.blur="{{ $base }}.explanation" rows="2" maxlength="500" class="field mt-1" placeholder="فقط برای خودتان؛ به کسی نشان داده نمی‌شود."></textarea>
                </label>
                @error($base.'.explanation')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
            @endif
        </div>

        <div class="mt-4 flex flex-wrap items-center justify-between gap-2 border-t border-stone-100 pt-3 text-xs">
            <span wire:loading.delay wire:target="answers.{{ $slot }}" class="text-stone-500">در حال ذخیره…</span>
            <span wire:loading.remove wire:target="answers.{{ $slot }}">
                @if ($item['answered'])
                    <span class="inline-flex items-center gap-1 font-semibold text-emerald-700"><x-ui.icon name="check" class="size-4"/>ذخیره شد</span>
                @elseif (! $item['required'])
                    <span class="text-stone-400">اختیاری؛ می‌توانید از آن بگذرید.</span>
                @endif
            </span>
            <span class="flex items-center gap-3">
                @if ($item['stored'] && $v->visibility->value === 'shareable')
                    <button type="button" wire:click="toggleShare('{{ $slot }}')" class="font-semibold text-brand-700 hover:underline">
                        {{ $item['shared'] ? 'اشتراک با آشنایی‌های پذیرفته‌شده: روشن' : 'اشتراک با آشنایی‌های پذیرفته‌شده: خاموش' }}
                    </button>
                @endif
                @if ($item['stored'])
                    <button type="button" wire:click="clearAnswer('{{ $slot }}')" wire:confirm="پاسخ این پرسش پاک شود؟" class="text-stone-500 hover:text-red-700 hover:underline">پاک کردن پاسخ</button>
                @endif
            </span>
        </div>
    @endif
</section>
