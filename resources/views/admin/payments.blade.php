<div>
    <x-ui.page-header title="پرداخت‌ها و کیف پول" description="پرداخت‌های درگاه، خریدهای بسته و دفتر کیف پول اعضا. همه ردیف‌های مالی تغییرناپذیرند."/>

    @if ($notice)
        <x-ui.alert :tone="$noticeTone" class="mb-6">{{ $notice }}</x-ui.alert>
    @endif

    <div class="mb-6 grid gap-4 sm:grid-cols-2">
        <x-ui.stat label="پرداخت موفق (۳۰ روز)" :value="fa_money($totals['paid30'])" icon="chart"/>
        <x-ui.stat label="پرداخت‌های در انتظار" :value="fa_num($totals['pending'])" icon="clock" tone="gold" hint="بررسی خودکار هر ۱۰ دقیقه"/>
    </div>

    <div class="mb-5 flex flex-wrap gap-2" role="tablist">
        @foreach (['payments' => 'پرداخت‌های درگاه', 'purchases' => 'خرید بسته', 'wallet' => 'دفتر کیف پول'] as $key => $label)
            <button type="button" role="tab" wire:click="$set('tab', '{{ $key }}')" aria-selected="{{ $tab === $key ? 'true' : 'false' }}" @class([
                'rounded-xl px-4 py-2 text-sm font-semibold transition',
                'bg-brand-700 text-white' => $tab === $key,
                'bg-white text-stone-600 ring-1 ring-stone-200 hover:text-stone-900' => $tab !== $key,
            ])>{{ $label }}</button>
        @endforeach
        @if ($tab === 'payments')
            <select wire:model.live="status" class="field ms-auto w-48" aria-label="وضعیت">
                <option value="">همه وضعیت‌ها</option>
                @foreach ($statuses as $s)<option value="{{ $s->value }}">{{ $s->label() }} ({{ $s->value }})</option>@endforeach
            </select>
        @endif
    </div>

    <x-ui.card padding="p-0">
        <div class="overflow-x-auto" wire:loading.class="opacity-60">
            @if ($rows->isEmpty())
                <x-ui.empty icon="document" title="ردیفی نیست"/>
            @else
                <table class="w-full min-w-[56rem] text-sm">
                    <thead class="bg-stone-50 text-right text-xs text-stone-500">
                        @if ($tab === 'payments')
                            <tr><th class="px-5 py-2.5">عضو</th><th class="px-5 py-2.5">مبلغ</th><th class="px-5 py-2.5">هدف</th><th class="px-5 py-2.5">درگاه</th><th class="px-5 py-2.5">وضعیت</th><th class="px-5 py-2.5">کد پیگیری / خطا</th><th class="px-5 py-2.5">زمان</th></tr>
                        @elseif ($tab === 'purchases')
                            <tr><th class="px-5 py-2.5">عضو</th><th class="px-5 py-2.5">بسته</th><th class="px-5 py-2.5">مبلغ</th><th class="px-5 py-2.5">وضعیت</th><th class="px-5 py-2.5">زمان</th><th class="px-5 py-2.5"></th></tr>
                        @else
                            <tr><th class="px-5 py-2.5">عضو</th><th class="px-5 py-2.5">نوع</th><th class="px-5 py-2.5">مبلغ</th><th class="px-5 py-2.5">مانده</th><th class="px-5 py-2.5">شرح</th><th class="px-5 py-2.5">زمان</th></tr>
                        @endif
                    </thead>
                    <tbody class="divide-y divide-stone-100">
                        @foreach ($rows as $row)
                            @if ($tab === 'payments')
                                <tr wire:key="p-{{ $row->id }}">
                                    <td class="px-5 py-2.5">{{ $row->user->fullName() }}</td>
                                    <td class="px-5 py-2.5 font-semibold">{{ fa_money($row->amount_rial) }}</td>
                                    <td class="px-5 py-2.5">{{ $row->purpose === 'purchase' ? 'خرید بسته' : 'شارژ' }}</td>
                                    <td class="px-5 py-2.5">{{ $row->gateway }}</td>
                                    <td class="px-5 py-2.5"><x-ui.badge :tone="$row->status->tone()">{{ $row->status->label() }}</x-ui.badge></td>
                                    <td class="px-5 py-2.5 font-mono text-xs" dir="ltr">{{ $row->gateway_ref ?? $row->failure_code ?? '—' }}@if ($row->card_mask) · {{ $row->card_mask }}@endif</td>
                                    <td class="px-5 py-2.5 text-stone-500">{{ \App\Support\Iran\Jalali::dateTime($row->created_at) }}</td>
                                </tr>
                            @elseif ($tab === 'purchases')
                                <tr wire:key="pu-{{ $row->id }}">
                                    <td class="px-5 py-2.5">{{ $row->user->fullName() }}</td>
                                    <td class="px-5 py-2.5">{{ $row->package->title }}</td>
                                    <td class="px-5 py-2.5 font-semibold">{{ fa_money($row->price_rial) }}</td>
                                    <td class="px-5 py-2.5"><x-ui.badge :tone="$row->status === 'completed' ? 'success' : 'neutral'">{{ $row->statusLabel() }}</x-ui.badge>@if ($row->refund_reason)<span class="block text-xs text-stone-500">{{ $row->refund_reason }}</span>@endif</td>
                                    <td class="px-5 py-2.5 text-stone-500">{{ \App\Support\Iran\Jalali::dateTime($row->completed_at) }}</td>
                                    <td class="px-5 py-2.5 text-left">
                                        @if ($row->status === 'completed')
                                            @can('payments.refund')<x-ui.button size="sm" variant="ghost" class="text-red-700" wire:click="openRefund({{ $row->id }})">بازپرداخت</x-ui.button>@endcan
                                        @endif
                                    </td>
                                </tr>
                            @else
                                <tr wire:key="w-{{ $row->id }}">
                                    <td class="px-5 py-2.5">{{ ($walletOwners[$row->wallet->user_id] ?? null)?->fullName() ?? '—' }}</td>
                                    <td class="px-5 py-2.5">{{ $row->type->label() }}</td>
                                    <td class="px-5 py-2.5 font-bold {{ $row->amount > 0 ? 'text-emerald-700' : 'text-red-700' }}"><bdi dir="ltr">{{ $row->amount > 0 ? '+' : '−' }}{{ fa_num(intdiv(abs($row->amount), 10)) }}</bdi> تومان</td>
                                    <td class="px-5 py-2.5">{{ fa_money($row->balance_after) }}</td>
                                    <td class="px-5 py-2.5 text-xs text-stone-500">{{ $row->note }}@if ($row->actor) · {{ $row->actor->fullName() }}@endif</td>
                                    <td class="px-5 py-2.5 text-stone-500">{{ \App\Support\Iran\Jalali::dateTime($row->created_at) }}</td>
                                </tr>
                            @endif
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>
        @if ($rows->hasPages())<div class="border-t border-stone-100 p-4">{{ $rows->links() }}</div>@endif
    </x-ui.card>

    <x-ui.modal model="showRefund" title="بازپرداخت خرید بسته">
        <form id="refund-form" wire:submit="refund" class="space-y-3">
            <p class="text-sm leading-7 text-stone-600">مبلغ خرید به کیف پول عضو برمی‌گردد، دوره عضویت این خرید لغو و اعتبارهای مصرف‌نشده‌اش حذف می‌شود. اگر از اعتبارهای این خرید استفاده شده باشد، بازپرداخت خودکار ممکن نیست.</p>
            <label for="refund-reason" class="block text-sm font-semibold text-stone-700">دلیل</label>
            <textarea id="refund-reason" wire:model="reason" rows="2" class="field @error('reason') field-invalid @enderror"></textarea>
            @error('reason')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
        </form>
        <x-slot:footer>
            <x-ui.button variant="secondary" size="sm" x-on:click="open = false">انصراف</x-ui.button>
            <x-ui.button type="submit" form="refund-form" size="sm" variant="danger" target="refund">بازپرداخت</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>
</div>
