<div>
    <a href="{{ route('admin.questionnaires.index') }}" class="mb-4 inline-flex items-center gap-1 text-sm font-semibold text-brand-700 hover:underline"><x-ui.icon name="arrow-left" class="size-4 rotate-180"/>پرسشنامه‌ها</a>
    <x-ui.page-header title="حوزه‌های ارزیابی و وزن‌ها" description="وزن هر حوزه در امتیاز کلی، حداقل پوشش لازم برای اعلام نتیجهٔ حوزه، حساسیت و اجازهٔ شرط‌های غیرقابل‌مذاکره. حداقل حوزه‌های معتبر برای نتیجهٔ کلی در «تنظیمات › ارزیابی هم‌خوانی» است."/>
    @if ($notice)<x-ui.alert tone="success" class="mb-4">{{ $notice }}</x-ui.alert>@endif

    <x-ui.card padding="p-0">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-stone-50 text-right text-xs text-stone-500">
                    <tr><th class="px-4 py-3">حوزه</th><th class="px-4 py-3">وزن</th><th class="px-4 py-3">حداقل پوشش</th><th class="px-4 py-3">حساسیت</th><th class="px-4 py-3">شرط غیرقابل‌مذاکره</th><th class="px-4 py-3">پرسش‌ها</th><th class="px-4 py-3"></th></tr>
                </thead>
                <tbody class="divide-y divide-stone-100">
                    @foreach ($domains as $d)
                        <tr wire:key="dom-{{ $d->id }}">
                            <td class="px-4 py-3"><p class="font-semibold {{ $d->is_active ? 'text-stone-900' : 'text-stone-400' }}">{{ $d->title }}</p><p class="text-xs text-stone-500">{{ $d->subdomains->pluck('title')->join('، ') }}</p></td>
                            <td class="px-4 py-3">{{ fa_num($d->weight) }}</td>
                            <td class="px-4 py-3">{{ fa_num($d->min_coverage_pct) }}٪ و {{ fa_num($d->min_comparable) }} پرسش</td>
                            <td class="px-4 py-3">{{ $d->default_sensitivity->label() }}</td>
                            <td class="px-4 py-3">{{ $d->hard_constraints_allowed ? 'مجاز' : 'نامجاز' }}</td>
                            <td class="px-4 py-3">{{ fa_num($d->questions_count) }}</td>
                            <td class="px-4 py-3 text-left"><button type="button" wire:click="edit({{ $d->id }})" class="font-semibold text-brand-700 hover:underline">ویرایش</button></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </x-ui.card>

    <x-ui.modal model="showDomain" title="ویرایش حوزه" max-width="max-w-2xl">
        @if ($editing)
            <form wire:submit="save" id="domain-form" class="space-y-4" novalidate>
                <x-ui.input name="form.title" label="عنوان"/>
                <x-ui.textarea name="form.description" label="توضیح کوتاه" rows="2" maxlength="500"/>
                <x-ui.textarea name="form.purpose_text" label="چرا این بخش را می‌پرسیم (برای اعضا)" rows="3" maxlength="500"/>
                <div class="grid gap-4 sm:grid-cols-3">
                    <x-ui.input name="form.weight" label="وزن در امتیاز کلی" ltr hint="۱ یعنی هم‌وزن بقیه"/>
                    <x-ui.input name="form.min_coverage_pct" label="حداقل پوشش (درصد)" ltr/>
                    <x-ui.input name="form.min_comparable" label="حداقل پرسش قابل مقایسه" ltr/>
                </div>
                <x-ui.select name="form.default_sensitivity" label="حساسیت" :placeholder="null" :options="collect($sensitivities)->mapWithKeys(fn ($s) => [$s->value => $s->label()])->all()" hint="«حساس» یعنی پیش از پاسخ از عضو رضایت گرفته می‌شود و موضوع پرسش‌ها در توضیح‌ها نام برده نمی‌شود."/>
                <label class="flex items-start gap-2 text-sm"><input type="checkbox" wire:model="form.hard_constraints_allowed" class="mt-1 size-4 rounded border-stone-300"><span>اعضا بتوانند پرسش‌های مجاز این حوزه را «غیرقابل‌مذاکره» علامت بزنند.<span class="block text-xs text-stone-500">برای سلامت، قومیت، زبان و ظاهر هرگز فعال نکنید (ARCHITECTURE §8).</span></span></label>
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model="form.is_active" class="size-4 rounded border-stone-300">فعال (در محاسبه به کار رود)</label>
            </form>
            <div class="mt-5 border-t border-stone-100 pt-4">
                <p class="mb-2 text-sm font-semibold text-stone-700">زیرحوزه‌ها</p>
                <p class="text-sm text-stone-600">{{ $editing->subdomains->pluck('title')->join('، ') ?: '—' }}</p>
                <form wire:submit="addSubdomain" class="mt-2 flex flex-wrap items-end gap-2">
                    <x-ui.input name="newSubdomain.key" label="کلید" ltr class="w-40"/>
                    <x-ui.input name="newSubdomain.title" label="عنوان" class="w-56"/>
                    <x-ui.button type="submit" size="sm" variant="secondary">افزودن</x-ui.button>
                </form>
            </div>
        @endif
        <x-slot:footer>
            <x-ui.button variant="secondary" x-on:click="open = false">انصراف</x-ui.button>
            <x-ui.button type="submit" form="domain-form" target="save">ذخیره</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>
</div>
