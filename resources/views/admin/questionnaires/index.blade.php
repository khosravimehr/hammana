<div>
    <x-ui.page-header title="پرسشنامه‌ها و بانک پرسش" description="هر پرسشنامه نسخه دارد: پیش‌نویس قابل ویرایش است و نسخهٔ منتشرشده هرگز تغییر نمی‌کند؛ هر تغییر، نسخهٔ تازه‌ای می‌سازد و پاسخ‌های قبلی اعضا حفظ می‌شود.">
        <div class="flex flex-wrap gap-2">
            @can('questionnaires.manage')<x-ui.button :href="route('admin.questionnaire-domains')" variant="secondary" size="sm">حوزه‌ها و وزن‌ها</x-ui.button>@endcan
            @can('compatibility.reports')<x-ui.button :href="route('admin.compatibility-reports')" variant="secondary" size="sm">گزارش‌ها</x-ui.button>@endcan
            <x-ui.button wire:click="$set('showCreate', true)" size="sm" icon="plus">پرسشنامهٔ تازه</x-ui.button>
        </div>
    </x-ui.page-header>

    @error('active')<x-ui.alert tone="danger" class="mb-4">{{ $message }}</x-ui.alert>@enderror

    <x-ui.card padding="p-0">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-stone-50 text-right text-xs text-stone-500">
                    <tr><th class="px-4 py-3">پرسشنامه</th><th class="px-4 py-3">حوزه</th><th class="px-4 py-3">نسخهٔ منتشرشده</th><th class="px-4 py-3">پیش‌نویس</th><th class="px-4 py-3">پرسش‌ها</th><th class="px-4 py-3">نمایش به اعضا</th><th class="px-4 py-3"></th></tr>
                </thead>
                <tbody class="divide-y divide-stone-100">
                    @foreach ($questionnaires as $q)
                        @php $published = $q->versions->firstWhere('status.value', 'published'); $draft = $q->versions->firstWhere('status.value', 'draft'); @endphp
                        <tr wire:key="qn-{{ $q->id }}">
                            <td class="px-4 py-3">
                                <p class="font-semibold text-stone-900">{{ $q->title }} @if ($q->isBasic())<x-ui.badge tone="brand">پایه</x-ui.badge>@endif</p>
                                <p class="text-xs text-stone-500" dir="ltr">{{ $q->key }}</p>
                            </td>
                            <td class="px-4 py-3 text-stone-600">{{ $q->domain?->title ?? '—' }}</td>
                            <td class="px-4 py-3">{{ $published ? 'نسخهٔ '.fa_num($published->version) : '—' }}</td>
                            <td class="px-4 py-3">@if ($draft)<x-ui.badge tone="warning">نسخهٔ {{ fa_num($draft->version) }}</x-ui.badge>@else — @endif</td>
                            <td class="px-4 py-3">{{ fa_num($published ? ($itemCounts[$published->id] ?? 0) : ($draft ? ($itemCounts[$draft->id] ?? 0) : 0)) }}</td>
                            <td class="px-4 py-3">
                                <button type="button" wire:click="toggleActive({{ $q->id }})" class="text-xs font-semibold {{ $q->is_active ? 'text-emerald-700' : 'text-stone-500' }} hover:underline">{{ $q->is_active ? 'فعال' : 'غیرفعال' }}</button>
                            </td>
                            <td class="px-4 py-3 text-left"><a href="{{ route('admin.questionnaires.edit', $q) }}" class="font-semibold text-brand-700 hover:underline">مدیریت</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </x-ui.card>

    <x-ui.modal model="showCreate" title="پرسشنامهٔ تازه">
        <form wire:submit="create" class="space-y-4" novalidate id="create-questionnaire">
            <x-ui.input name="form.key" label="کلید (انگلیسی، یکتا)" ltr placeholder="domain.example" hint="مثلاً domain.example؛ بعداً قابل تغییر نیست."/>
            <x-ui.input name="form.title" label="عنوان"/>
            <x-ui.textarea name="form.description" label="توضیح برای اعضا" rows="2"/>
            <x-ui.select name="form.domain_id" label="حوزه (اختیاری)" placeholder="بدون حوزه" :options="$domains->pluck('title', 'id')->all()"/>
            <x-ui.input name="form.estimated_minutes" label="زمان تقریبی پاسخ (دقیقه)" type="number" ltr/>
        </form>
        <x-slot:footer>
            <x-ui.button variant="secondary" x-on:click="open = false">انصراف</x-ui.button>
            <x-ui.button type="submit" form="create-questionnaire" target="create">ساخت پیش‌نویس</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>
</div>
