<div>
    <x-ui.page-header title="عضویت و بسته" description="یک بسته عضویت قابل تنظیم. هر ذخیره، نسخه تازه‌ای می‌سازد و خریدهای قبلی با قیمت و شرایط خودشان باقی می‌مانند."/>

    @if ($notice)
        <x-ui.alert tone="success" class="mb-6">{{ $notice }}</x-ui.alert>
    @endif

    <div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-ui.stat label="اعضای دارای عضویت فعال" :value="fa_num($stats['active'])" icon="users"/>
        <x-ui.stat label="در دوره آزمایشی" :value="fa_num($stats['trial'])" icon="clock" tone="neutral"/>
        <x-ui.stat label="خرید بسته (۳۰ روز)" :value="fa_num($stats['purchases30'])" icon="sparkles" tone="gold"/>
        <x-ui.stat label="فروش (۳۰ روز)" :value="fa_money($stats['revenue30'])" icon="chart"/>
    </div>

    <div class="grid gap-6 xl:grid-cols-3">
        <x-ui.card title="تنظیم بسته" class="xl:col-span-2">
            <form wire:submit="save" class="space-y-4" novalidate>
                <x-ui.input name="title" label="عنوان بسته" placeholder="بسته عضویت سه‌ماهه"/>
                <div class="grid gap-4 sm:grid-cols-3">
                    <x-ui.input name="priceToman" label="قیمت (تومان)" ltr inputmode="numeric"/>
                    <x-ui.input name="credits" label="اعتبار معرفی" type="number" ltr/>
                    <x-ui.input name="validityDays" label="مدت عضویت (روز)" type="number" ltr/>
                </div>
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model="creditsExpire" class="size-4 rounded border-stone-300 text-brand-700">اعتبارهای خریداری‌شده در پایان دوره منقضی شوند</label>
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model="isActive" class="size-4 rounded border-stone-300 text-brand-700">بسته برای فروش فعال باشد</label>
                <x-ui.button type="submit" target="save" icon="check">ذخیره نسخه تازه</x-ui.button>
            </form>
        </x-ui.card>

        <x-ui.card title="نسخه‌های بسته" padding="p-0">
            @forelse ($versions as $v)
                <div class="border-b border-stone-100 px-5 py-3 text-sm last:border-0">
                    <div class="flex items-center justify-between gap-2"><span class="font-semibold">{{ $v->title }}</span>@if ($v->is_active)<x-ui.badge tone="success">فعال</x-ui.badge>@endif</div>
                    <p class="text-xs text-stone-500">{{ fa_money($v->price_rial) }} · {{ fa_num($v->credits) }} اعتبار · {{ fa_num($v->validity_days) }} روز · {{ fa_date($v->created_at) }}</p>
                </div>
            @empty
                <x-ui.empty icon="sparkles" title="هنوز بسته‌ای تعریف نشده است"/>
            @endforelse
        </x-ui.card>
    </div>
</div>
