<div>
    <x-ui.page-header title="گزارش رخدادها" description="سابقه تغییرناپذیر رخدادهای امنیتی و اقدامات مدیریتی. مقادیر حساس (رمز، کد تأیید، کلیدها) هرگز ثبت نمی‌شوند."/>

    <form class="card mb-6 grid gap-3 p-4 sm:grid-cols-2 xl:grid-cols-4" wire:submit.prevent>
        <div class="space-y-1">
            <label for="audit-action" class="text-xs font-semibold text-stone-600">نوع رخداد</label>
            <select id="audit-action" wire:model.live="action" class="field">
                <option value="">همه رخدادها</option>
                @foreach ($actions as $action)
                    <option value="{{ $action }}">{{ $action }}</option>
                @endforeach
            </select>
        </div>
        <div class="space-y-1">
            <label for="audit-actor" class="text-xs font-semibold text-stone-600">انجام‌دهنده (شماره موبایل یا شناسه)</label>
            <input id="audit-actor" wire:model.live.debounce.400ms="actor" dir="ltr" class="field">
        </div>
        <div class="space-y-1">
            <label for="audit-subject" class="text-xs font-semibold text-stone-600">درباره کاربر (شناسه)</label>
            <input id="audit-subject" wire:model.live.debounce.400ms="subject" dir="ltr" inputmode="numeric" class="field">
        </div>
        <div class="space-y-1">
            <label for="audit-days" class="text-xs font-semibold text-stone-600">بازه</label>
            <select id="audit-days" wire:model.live="days" class="field">
                <option value="">همه زمان‌ها</option>
                <option value="1">۲۴ ساعت اخیر</option>
                <option value="7">۷ روز اخیر</option>
                <option value="30">۳۰ روز اخیر</option>
                <option value="90">۹۰ روز اخیر</option>
            </select>
        </div>
    </form>

    <x-ui.card padding="p-0">
        <div wire:loading.class="opacity-60" class="transition">
            @include('admin.partials.audit-table', ['logs' => $logs])
        </div>
        @if ($logs->hasPages())
            <div class="border-t border-stone-100 px-5 py-3">{{ $logs->links() }}</div>
        @endif
    </x-ui.card>
</div>
