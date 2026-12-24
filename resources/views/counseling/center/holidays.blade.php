<div>
    <x-ui.page-header title="تعطیلات مرکز" description="در روزهای تعطیل هیچ نوبتی برای مشاوران مرکز ساخته نمی‌شود. تعطیلات رسمی را هم اینجا وارد کنید. نوبت‌های ثبت‌شده خودکار لغو نمی‌شوند."/>
    <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_22rem]">
        <x-ui.card padding="p-0">
            @forelse ($holidays as $h)
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-stone-100 px-5 py-3 last:border-0" wire:key="h-{{ $h->id }}">
                    <p class="text-sm"><span class="font-semibold">{{ fa_date($h->starts_at, 'l j F Y') }}</span>@if (! $h->starts_at->isSameDay($h->ends_at)) تا <span class="font-semibold">{{ fa_date($h->ends_at, 'l j F Y') }}</span>@endif @if ($h->reason)<span class="text-stone-500"> · {{ $h->reason }}</span>@endif</p>
                    <button type="button" wire:click="remove({{ $h->id }})" wire:confirm="این تعطیلی حذف شود؟" class="text-sm font-semibold text-red-700 hover:underline">حذف</button>
                </div>
            @empty
                <div class="p-5"><x-ui.empty icon="clock" title="تعطیلی پیش رویی ثبت نشده است"/></div>
            @endforelse
        </x-ui.card>
        <x-ui.card title="افزودن تعطیلی">
            <form wire:submit="add" class="space-y-4" novalidate>
                <x-ui.input name="from_date" label="از تاریخ" ltr placeholder="۱۴۰۵/۰۱/۰۱"/>
                <x-ui.input name="to_date" label="تا تاریخ (خالی = یک روز)" ltr/>
                <x-ui.input name="reason" label="مناسبت (اختیاری)" maxlength="200"/>
                <x-ui.button type="submit" block target="add">ثبت تعطیلی</x-ui.button>
            </form>
        </x-ui.card>
    </div>
</div>
