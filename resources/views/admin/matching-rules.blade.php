<div>
    <x-ui.page-header title="قواعد تطبیق" description="هر قاعده «خواسته یا ویژگی عضو» را با «ویژگی فرد مقابل» مقایسه می‌کند و در هر دو جهت اجرا می‌شود. شرط‌های الزامی، افراد ناهمخوان را از فهرست حذف می‌کنند؛ ترجیحات وزن‌دار امتیاز هم‌خوانی را می‌سازند.">
        <x-ui.button icon="plus" wire:click="create">قاعده تازه</x-ui.button>
    </x-ui.page-header>

    @if ($notice)
        <x-ui.alert tone="success" class="mb-6">{{ $notice }}</x-ui.alert>
    @endif

    <x-ui.card padding="p-0">
        @if ($rules->isEmpty())
            <x-ui.empty icon="sliders" title="هنوز قاعده‌ای تعریف نشده است" text="بدون قاعده، همه اعضای واجد شرایط نمایش داده می‌شوند و هم‌خوانی محاسبه نمی‌شود."/>
        @else
            <div class="overflow-x-auto">
                <table class="w-full min-w-[56rem] text-sm">
                    <thead class="bg-stone-50 text-right text-xs text-stone-500">
                        <tr>
                            <th class="px-5 py-2.5 font-semibold">قاعده</th>
                            <th class="px-5 py-2.5 font-semibold">نوع</th>
                            <th class="px-5 py-2.5 font-semibold">مقایسه</th>
                            <th class="px-5 py-2.5 font-semibold">سمت عضو ← سمت مقابل</th>
                            <th class="px-5 py-2.5"><span class="sr-only">ویرایش</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-stone-100">
                        @foreach ($rules as $rule)
                            <tr @class(['opacity-60' => ! $rule->is_active]) wire:key="rule-{{ $rule->id }}">
                                <td class="px-5 py-3">
                                    <p class="font-semibold text-stone-900">{{ $rule->name }}</p>
                                    <p class="text-xs text-stone-500">{{ $rule->explanation }}</p>
                                </td>
                                <td class="px-5 py-3">
                                    <x-ui.badge :tone="$rule->kind->value === 'mandatory' ? 'danger' : 'brand'">{{ $rule->kind->label() }}</x-ui.badge>
                                    @if ($rule->kind->value === 'weighted')<span class="ms-1 text-xs text-stone-500">وزن {{ fa_num($rule->weight) }}</span>@endif
                                    @unless ($rule->is_active)<x-ui.badge>غیرفعال</x-ui.badge>@endunless
                                </td>
                                <td class="px-5 py-3">{{ $rule->comparison->label() }}@if ($rule->tolerance)<span class="text-xs text-stone-500"> (±{{ fa_num($rule->tolerance) }})</span>@endif</td>
                                <td class="px-5 py-3 text-xs leading-6 text-stone-600">{{ $sources->label($rule->left_source) }} ← {{ $sources->label($rule->right_source) }}</td>
                                <td class="px-5 py-3 text-left"><x-ui.button size="sm" variant="ghost" icon="pencil" wire:click="edit({{ $rule->id }})">ویرایش</x-ui.button></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-ui.card>

    <x-ui.modal model="showForm" :title="$editingId ? 'ویرایش قاعده' : 'قاعده تازه'" max-width="max-w-2xl">
        @if ($form !== [])
            <form id="rule-form" wire:submit="save" class="space-y-4" novalidate>
                <x-ui.input name="form.name" label="نام قاعده" placeholder="مثلاً: سن در بازه مطلوب"/>
                <div class="grid gap-4 sm:grid-cols-3">
                    <x-ui.select name="form.kind" label="نوع" :options="collect($kinds)->mapWithKeys(fn ($k) => [$k->value => $k->label()])->all()" :placeholder="null" live/>
                    @if ($form['kind'] === 'weighted')
                        <x-ui.input name="form.weight" label="وزن (۱ تا ۱۰)" type="number" ltr min="1" max="10"/>
                    @endif
                    <x-ui.select name="form.comparison" label="مقایسه" :options="collect($comparisons)->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all()" :placeholder="null" live/>
                </div>
                <p class="text-xs text-stone-500">{{ \App\Modules\Matching\Enums\Comparison::from($form['comparison'])->help() }}</p>
                <div class="grid gap-4 sm:grid-cols-2">
                    @foreach (['left_source' => 'سمت عضو (خواسته یا ویژگی من)', 'right_source' => 'سمت فرد مقابل (ویژگی او)'] as $key => $label)
                        <div class="space-y-1.5">
                            <label for="f-{{ $key }}" class="block text-sm font-semibold text-stone-700">{{ $label }}</label>
                            <select id="f-{{ $key }}" wire:model="form.{{ $key }}" class="field @error('form.'.$key) field-invalid @enderror">
                                <option value="">انتخاب کنید</option>
                                @foreach ($catalog as $group => $items)
                                    <optgroup label="{{ $group }}">
                                        @foreach ($items as $value => $text)<option value="{{ $value }}">{{ $text }}</option>@endforeach
                                    </optgroup>
                                @endforeach
                            </select>
                            @error('form.'.$key)<p class="text-sm text-red-600">{{ $message }}</p>@enderror
                        </div>
                    @endforeach
                </div>
                @if ($form['comparison'] === 'near')
                    <x-ui.input name="form.tolerance" label="تحمل (بیشترین فاصله قابل‌قبول)" type="number" ltr class="sm:w-60"/>
                @endif
                <x-ui.input name="form.explanation" label="توضیح برای اعضا وقتی این عامل هم‌خوان است" placeholder="مثلاً: هر دو دیدگاه مشابهی درباره فرزندآوری دارید."/>
                <p class="text-xs leading-6 text-stone-500">توضیح را کلی بنویسید و پاسخ خصوصی کسی را فاش نکنید. عدد امتیاز هرگز به اعضا نمایش داده نمی‌شود.</p>
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model="form.is_active" class="size-4 rounded border-stone-300 text-brand-700">فعال</label>
            </form>
        @endif
        <x-slot:footer>
            <x-ui.button variant="secondary" size="sm" x-on:click="open = false">انصراف</x-ui.button>
            <x-ui.button type="submit" form="rule-form" size="sm" target="save">ذخیره</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>
</div>
