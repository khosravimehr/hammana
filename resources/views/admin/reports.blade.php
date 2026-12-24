<div>
    <x-ui.page-header title="گزارش‌های تخلف" description="گزارش‌هایی که اعضا درباره پروفایل‌ها ثبت کرده‌اند. هویت گزارش‌دهنده به عضو گزارش‌شده اعلام نمی‌شود."/>

    @if ($notice)
        <x-ui.alert tone="success" class="mb-6">{{ $notice }}</x-ui.alert>
    @endif

    <div class="mb-5 flex flex-wrap gap-2" role="tablist">
        @foreach ($statuses as $s)
            <button type="button" role="tab" wire:click="$set('status', '{{ $s->value }}')" aria-selected="{{ $status === $s->value ? 'true' : 'false' }}" @class([
                'rounded-xl px-4 py-2 text-sm font-semibold transition',
                'bg-brand-700 text-white' => $status === $s->value,
                'bg-white text-stone-600 ring-1 ring-stone-200 hover:text-stone-900' => $status !== $s->value,
            ])>{{ $s->label() }}@if ($s->value === 'open') ({{ fa_num($openCount) }})@endif</button>
        @endforeach
    </div>

    <x-ui.card padding="p-0">
        @if ($reports->isEmpty())
            <x-ui.empty icon="check-circle" title="گزارشی در این وضعیت نیست"/>
        @else
            <div class="overflow-x-auto">
                <table class="w-full min-w-[48rem] text-sm">
                    <thead class="bg-stone-50 text-right text-xs text-stone-500">
                        <tr>
                            <th class="px-5 py-2.5 font-semibold">عضو گزارش‌شده</th>
                            <th class="px-5 py-2.5 font-semibold">موضوع</th>
                            <th class="px-5 py-2.5 font-semibold">گزارش‌دهنده</th>
                            <th class="px-5 py-2.5 font-semibold">زمان</th>
                            <th class="px-5 py-2.5 font-semibold">وضعیت</th>
                            <th class="px-5 py-2.5"><span class="sr-only">بررسی</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-stone-100">
                        @foreach ($reports as $report)
                            <tr wire:key="rep-{{ $report->id }}">
                                <td class="px-5 py-3 font-semibold">
                                    @can('members.view')
                                        <a href="{{ route('admin.users.show', $report->reported) }}" class="hover:text-brand-700">{{ $report->reported->fullName() }}</a>
                                    @else
                                        {{ $report->reported->fullName() }}
                                    @endcan
                                </td>
                                <td class="px-5 py-3">{{ $report->category->label() }}</td>
                                <td class="px-5 py-3 text-stone-600">{{ $report->reporter->fullName() }}</td>
                                <td class="px-5 py-3 text-stone-500">{{ \App\Support\Iran\Jalali::ago($report->created_at) }}</td>
                                <td class="px-5 py-3"><x-ui.badge :tone="$report->status->tone()">{{ $report->status->label() }}</x-ui.badge></td>
                                <td class="px-5 py-3 text-left"><x-ui.button size="sm" variant="secondary" wire:click="open({{ $report->id }})">بررسی</x-ui.button></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($reports->hasPages())<div class="border-t border-stone-100 p-4">{{ $reports->links() }}</div>@endif
        @endif
    </x-ui.card>

    <x-ui.modal model="showReport" title="بررسی گزارش" max-width="max-w-xl">
        @if ($current)
            <dl class="space-y-2.5 text-sm">
                <div class="flex justify-between gap-3"><dt class="text-stone-500">عضو گزارش‌شده</dt><dd class="font-semibold">{{ $current->reported->fullName() }} <span class="text-xs text-stone-400">({{ $current->reported->status->label() }})</span></dd></div>
                <div class="flex justify-between gap-3"><dt class="text-stone-500">گزارش‌دهنده</dt><dd>{{ $current->reporter->fullName() }}</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-stone-500">موضوع</dt><dd>{{ $current->category->label() }}</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-stone-500">زمان</dt><dd>{{ \App\Support\Iran\Jalali::dateTime($current->created_at) }}</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-stone-500">گزارش‌های دیگر درباره این عضو</dt><dd>{{ fa_num($previousAgainst) }}</dd></div>
            </dl>
            <div class="mt-4 rounded-xl bg-stone-50 p-3 text-sm leading-7 whitespace-pre-line text-stone-700">{{ $current->description ?: 'توضیحی ثبت نشده است.' }}</div>

            @if ($current->status->value === 'open')
                @can('reports.handle')
                    <div class="mt-4 space-y-1.5">
                        <label for="report-note" class="block text-sm font-semibold text-stone-700">نتیجه بررسی</label>
                        <textarea id="report-note" wire:model="note" rows="3" maxlength="1000" class="field @error('note') field-invalid @enderror" placeholder="اقدام انجام‌شده یا دلیل رد"></textarea>
                        @error('note')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
                        @if (auth()->user()->can('members.restrict') || auth()->user()->can('members.suspend'))
                            <p class="text-xs leading-6 text-stone-500">برای اخطار، محدودیت یا تعلیق، از <a href="{{ route('admin.users.show', ['user' => $current->reported, 'report' => $current->id]) }}" class="font-semibold text-brand-700 underline">صفحه عضو</a> اقدام کنید (به این گزارش پیوند می‌خورد) و سپس گزارش را ببندید.</p>
                        @endif
                    </div>
                @endcan
            @else
                <div class="mt-4 text-sm leading-7 text-stone-600">
                    <x-ui.badge :tone="$current->status->tone()">{{ $current->status->label() }}</x-ui.badge>
                    توسط {{ $current->handler?->fullName() ?? '—' }} در {{ fa_date($current->handled_at) }}
                    <p class="mt-2">{{ $current->resolution_note }}</p>
                </div>
            @endif
        @endif
        <x-slot:footer>
            <x-ui.button variant="secondary" size="sm" x-on:click="open = false">بستن</x-ui.button>
            @if ($current && $current->status->value === 'open')
                @can('reports.handle')
                    <x-ui.button size="sm" variant="ghost" wire:click="close('dismissed')" target="close">رد گزارش</x-ui.button>
                    <x-ui.button size="sm" wire:click="close('resolved')" target="close">رسیدگی شد</x-ui.button>
                @endcan
            @endif
        </x-slot:footer>
    </x-ui.modal>
</div>
