<div>
    <x-ui.page-header title="فیلدهای پروفایل" description="فیلدهای تکمیلی پروفایل اعضا را بدون تغییر کد اضافه یا ویرایش کنید. فیلدها حذف نمی‌شوند؛ غیرفعال کنید تا پاسخ‌های قبلی معتبر بمانند.">
        <x-ui.button icon="plus" wire:click="create">فیلد تازه</x-ui.button>
    </x-ui.page-header>

    @if ($notice)
        <x-ui.alert tone="success" class="mb-6">{{ $notice }}</x-ui.alert>
    @endif

    <x-ui.card padding="p-0">
        @if ($fields->isEmpty())
            <x-ui.empty icon="sliders" title="هنوز فیلدی تعریف نشده است"/>
        @else
            <div class="overflow-x-auto">
                <table class="w-full min-w-[48rem] text-sm">
                    <thead class="bg-stone-50 text-right text-xs text-stone-500">
                        <tr>
                            <th class="px-5 py-2.5 font-semibold">عنوان</th>
                            <th class="px-5 py-2.5 font-semibold">نوع</th>
                            <th class="px-5 py-2.5 font-semibold">ویژگی‌ها</th>
                            <th class="px-5 py-2.5 font-semibold">پاسخ‌ها</th>
                            <th class="px-5 py-2.5"><span class="sr-only">ویرایش</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-stone-100">
                        @foreach ($fields as $field)
                            <tr @class(['opacity-60' => ! $field->is_active]) wire:key="attr-{{ $field->id }}">
                                <td class="px-5 py-3">
                                    <p class="font-semibold text-stone-900">{{ $field->label }}</p>
                                    <p class="font-mono text-xs text-stone-400" dir="ltr">{{ $field->key }}</p>
                                </td>
                                <td class="px-5 py-3">{{ $field->type->label() }}@if ($field->type->hasOptions())<span class="text-stone-400"> ({{ fa_num(count($field->options ?? [])) }} گزینه)</span>@endif</td>
                                <td class="px-5 py-3">
                                    <div class="flex flex-wrap gap-1">
                                        <x-ui.badge :tone="$field->is_active ? 'success' : 'neutral'">{{ $field->is_active ? 'فعال' : 'غیرفعال' }}</x-ui.badge>
                                        @if ($field->is_required)<x-ui.badge tone="warning">الزامی</x-ui.badge>@endif
                                        <x-ui.badge>{{ $field->visible_to_members ? 'نمایش به اعضا' : 'خصوصی' }}</x-ui.badge>
                                        @if ($field->is_filterable)<x-ui.badge tone="brand">قابل فیلتر</x-ui.badge>@endif
                                    </div>
                                </td>
                                <td class="px-5 py-3">{{ fa_num($field->values_count) }}</td>
                                <td class="px-5 py-3 text-left"><x-ui.button size="sm" variant="ghost" icon="pencil" wire:click="edit({{ $field->id }})">ویرایش</x-ui.button></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-ui.card>

    <x-ui.modal model="showForm" :title="$editingId ? 'ویرایش فیلد' : 'فیلد تازه'" max-width="max-w-2xl">
        <form id="attr-form" wire:submit="save" class="space-y-4" novalidate>
            <div class="grid gap-4 sm:grid-cols-2">
                <x-ui.input name="label" label="عنوان فیلد"/>
                <x-ui.select name="type" label="نوع پاسخ" :options="collect($types)->mapWithKeys(fn ($t) => [$t->value => $t->label()])->all()" :placeholder="null" live/>
            </div>
            <x-ui.input name="help_text" label="راهنما (اختیاری)"/>

            @if (in_array($type, ['select', 'multiselect'], true))
                <fieldset class="space-y-2">
                    <legend class="text-sm font-semibold text-stone-700">گزینه‌ها</legend>
                    @foreach ($options as $i => $option)
                        <div class="flex gap-2" wire:key="opt-{{ $i }}-{{ $option['value'] ?? 'new' }}">
                            <input type="text" wire:model="options.{{ $i }}.label" class="field" aria-label="گزینه {{ fa_num($i + 1) }}" maxlength="80">
                            <button type="button" wire:click="removeOption({{ $i }})" class="rounded-lg px-2 text-stone-400 hover:bg-red-50 hover:text-red-600" aria-label="حذف گزینه"><x-ui.icon name="trash"/></button>
                        </div>
                    @endforeach
                    @error('options')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
                    <x-ui.button size="sm" variant="ghost" icon="plus" wire:click="addOption">افزودن گزینه</x-ui.button>
                    @if ($editingId)<p class="text-xs text-stone-500">تغییر متن گزینه، پاسخ‌های قبلی را حفظ می‌کند. حذف گزینه، پاسخ‌هایی را که آن را انتخاب کرده‌اند بی‌اثر می‌کند.</p>@endif
                </fieldset>
            @elseif ($type === 'number')
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-ui.input name="min" label="حداقل" type="number" ltr/>
                    <x-ui.input name="max" label="حداکثر" type="number" ltr/>
                </div>
            @endif

            <div class="grid gap-3 sm:grid-cols-3">
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model="is_required" class="size-4 rounded border-stone-300 text-brand-700">الزامی برای تکمیل پروفایل</label>
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model="visible_to_members" class="size-4 rounded border-stone-300 text-brand-700">نمایش به دیگر اعضا</label>
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model="is_active" class="size-4 rounded border-stone-300 text-brand-700">فعال</label>
                @if (in_array($type, ['select', 'boolean'], true))
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model="is_filterable" class="size-4 rounded border-stone-300 text-brand-700">فیلتر در جست‌وجوی اعضا</label>
                @endif
            </div>
            <x-ui.input name="sort_order" label="ترتیب نمایش" type="number" ltr class="sm:w-40"/>
            @if ($is_required)
                <x-ui.alert tone="warning">الزامی کردن فیلد، پروفایل اعضایی را که به آن پاسخ نداده‌اند ناقص می‌کند.</x-ui.alert>
            @endif
        </form>
        <x-slot:footer>
            <x-ui.button variant="secondary" size="sm" x-on:click="open = false">انصراف</x-ui.button>
            <x-ui.button type="submit" form="attr-form" size="sm" target="save">ذخیره</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>
</div>
