<div>
    <x-ui.page-header title="آشنایی با اعضا" description="دیدن پروفایل‌ها رایگان و نامحدود است و از اعتبار معرفی کم نمی‌کند."/>

    @if ($blocker)
        <x-ui.card>
            <x-ui.empty icon="user" title="ابتدا پروفایل خود را کامل کنید" text="برای دیدن پروفایل‌های پیشنهادی، اطلاعات ضروری پروفایل شما باید کامل باشد تا پیشنهادها متناسب با شما باشد.">
                <x-ui.button :href="route('profile.edit')">تکمیل پروفایل</x-ui.button>
            </x-ui.empty>
        </x-ui.card>
    @else
        <div class="grid gap-6 lg:grid-cols-[17rem_minmax(0,1fr)]" x-data="{ filters: false }">
            {{-- Filters --}}
            <div>
                <button type="button" class="mb-3 flex w-full items-center justify-between rounded-xl border border-stone-200 bg-white px-4 py-2.5 text-sm font-semibold lg:hidden" x-on:click="filters = ! filters" :aria-expanded="filters">
                    <span class="flex items-center gap-2"><x-ui.icon name="sliders" class="size-5"/>فیلترها @if ($activeFilters)<x-ui.badge tone="brand">{{ fa_num($activeFilters) }}</x-ui.badge>@endif</span>
                    <x-ui.icon name="chevron-left" class="size-4 -rotate-90"/>
                </button>
                <aside class="card space-y-5 p-5 lg:block" :class="filters ? 'block' : 'hidden'" aria-label="فیلترها">
                    <fieldset class="space-y-1.5">
                        <legend class="text-sm font-semibold text-stone-700">سن</legend>
                        <div class="grid grid-cols-2 gap-2">
                            <input type="number" wire:model.live.debounce.500ms="age_min" class="field" placeholder="از" min="18" max="90" aria-label="حداقل سن" dir="ltr">
                            <input type="number" wire:model.live.debounce.500ms="age_max" class="field" placeholder="تا" min="18" max="90" aria-label="حداکثر سن" dir="ltr">
                        </div>
                    </fieldset>
                    <div class="space-y-1.5">
                        <label for="flt-province" class="text-sm font-semibold text-stone-700">استان</label>
                        <select id="flt-province" wire:model.live="province_id" class="field">
                            <option value="">همه استان‌ها</option>
                            @foreach ($provinces as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach
                        </select>
                        @if ($province_id !== '')
                            <select wire:model.live="city_id" class="field mt-2" aria-label="شهر" wire:key="flt-city-{{ $province_id }}">
                                <option value="">همه شهرها</option>
                                @foreach ($cities as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach
                            </select>
                        @endif
                    </div>
                    <fieldset class="space-y-1.5">
                        <legend class="text-sm font-semibold text-stone-700">تحصیلات</legend>
                        <div class="flex flex-wrap gap-1.5">
                            @foreach ($educations as $value => $label)
                                <label class="cursor-pointer rounded-lg border border-stone-200 px-2.5 py-1 text-xs has-[:checked]:border-brand-600 has-[:checked]:bg-brand-50 has-[:checked]:text-brand-800">
                                    <input type="checkbox" wire:model.live="education" value="{{ $value }}" class="sr-only">{{ $label }}
                                </label>
                            @endforeach
                        </div>
                    </fieldset>
                    <fieldset class="space-y-1.5">
                        <legend class="text-sm font-semibold text-stone-700">وضعیت تأهل</legend>
                        @foreach ($maritalStatuses as $value => $label)
                            <label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model.live="marital_status" value="{{ $value }}" class="size-4 rounded border-stone-300 text-brand-700">{{ $label }}</label>
                        @endforeach
                    </fieldset>
                    <fieldset class="space-y-1.5">
                        <legend class="text-sm font-semibold text-stone-700">قد (سانتی‌متر)</legend>
                        <div class="grid grid-cols-2 gap-2">
                            <input type="number" wire:model.live.debounce.500ms="height_min" class="field" placeholder="از" aria-label="حداقل قد" dir="ltr">
                            <input type="number" wire:model.live.debounce.500ms="height_max" class="field" placeholder="تا" aria-label="حداکثر قد" dir="ltr">
                        </div>
                    </fieldset>
                    @foreach ($attributeFilters as $attribute)
                        <div class="space-y-1.5" wire:key="af-{{ $attribute->id }}">
                            <label for="af-{{ $attribute->key }}" class="text-sm font-semibold text-stone-700">{{ $attribute->label }}</label>
                            <select id="af-{{ $attribute->key }}" wire:model.live="attr.{{ $attribute->key }}" class="field">
                                <option value="">فرقی نمی‌کند</option>
                                @foreach ($attribute->type->value === 'boolean' ? ['1' => 'بله', '0' => 'خیر'] : $attribute->optionMap() as $v => $l)
                                    <option value="{{ $v }}">{{ $l }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endforeach
                    <div class="space-y-2 border-t border-stone-100 pt-4">
                        <label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model.live="verified_only" class="size-4 rounded border-stone-300 text-brand-700">فقط اعضای احراز هویت‌شده</label>
                        <label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model.live="with_photo" class="size-4 rounded border-stone-300 text-brand-700">فقط اعضای دارای عکس</label>
                    </div>
                    @if ($activeFilters)
                        <button type="button" wire:click="clearFilters" class="text-sm font-semibold text-brand-700 hover:underline">پاک کردن همه فیلترها</button>
                    @endif
                </aside>
            </div>

            {{-- Results --}}
            <div class="min-w-0">
                <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                    <p class="text-sm text-stone-600"><span class="font-bold text-stone-900">{{ fa_num($results->total()) }}</span> پروفایل</p>
                    <div class="flex rounded-xl bg-white p-1 ring-1 ring-stone-200" role="radiogroup" aria-label="مرتب‌سازی">
                        @foreach (['best' => 'بیشترین هم‌خوانی', 'newest' => 'جدیدترین'] as $key => $label)
                            <button type="button" role="radio" aria-checked="{{ $sort === $key ? 'true' : 'false' }}" wire:click="$set('sort', '{{ $key }}')" @class([
                                'rounded-lg px-3 py-1.5 text-sm font-semibold transition',
                                'bg-brand-700 text-white' => $sort === $key,
                                'text-stone-600 hover:text-stone-900' => $sort !== $key,
                            ])>{{ $label }}</button>
                        @endforeach
                    </div>
                </div>

                <div wire:loading.class="opacity-60" class="transition">
                    @if ($results->isEmpty())
                        <x-ui.card><x-ui.empty icon="search" title="پروفایلی با این شرایط پیدا نشد" text="فیلترها را کمتر کنید یا بعداً دوباره سر بزنید؛ اعضای تازه هر روز اضافه می‌شوند."/></x-ui.card>
                    @else
                        <div class="grid gap-5 sm:grid-cols-2 xl:grid-cols-3">
                            @foreach ($results as $card)
                                @include('matching.partials.candidate-card', ['card' => $card])
                            @endforeach
                        </div>
                        <div class="mt-6">{{ $results->links() }}</div>
                    @endif
                </div>
                <p class="mt-6 text-xs leading-6 text-stone-500">میزان هم‌خوانی بر پایه پاسخ‌ها و ترجیحات اعلام‌شده محاسبه می‌شود و پیش‌بینی قطعی موفقیت ازدواج نیست.</p>
            </div>
        </div>
    @endif
</div>
