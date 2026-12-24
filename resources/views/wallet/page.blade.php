<div>
    <x-ui.page-header title="کیف پول" description="موجودی ریالی برای خرید بسته عضویت. موجودی کیف پول با اعتبار معرفی یکی نیست."/>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6">
            <x-ui.stat label="موجودی" :value="fa_money($balance)" icon="sparkles" tone="gold"/>
            <x-ui.card title="شارژ کیف پول">
                <form wire:submit="deposit" class="space-y-4" novalidate>
                    <div class="flex flex-wrap gap-2">
                        @foreach ($presets as $p)
                            <button type="button" wire:click="$set('amount', '{{ $p }}')" class="rounded-lg border border-stone-200 px-3 py-1.5 text-sm hover:border-brand-400 hover:bg-brand-50">{{ fa_num($p) }}</button>
                        @endforeach
                    </div>
                    <x-ui.input name="amount" label="مبلغ (تومان)" ltr inputmode="numeric" placeholder="۵۰۰٬۰۰۰"/>
                    <x-ui.button type="submit" block target="deposit" icon="arrow-left">پرداخت از درگاه</x-ui.button>
                    <p class="text-xs leading-6 text-stone-500">پس از پرداخت، مبلغ فقط با تأیید مستقیم بانک به کیف پول اضافه می‌شود. برداشت نقدی از کیف پول از طریق پشتیبانی انجام می‌شود.</p>
                </form>
            </x-ui.card>
            <x-ui.card title="پرداخت‌های اخیر">
                @forelse ($payments as $p)
                    <div class="flex items-center justify-between gap-3 border-b border-stone-100 py-2 text-sm last:border-0">
                        <div>
                            <p>{{ fa_money($p->amount_rial) }} <span class="text-xs text-stone-500">· {{ $p->purpose === 'purchase' ? 'خرید بسته' : 'شارژ' }}</span></p>
                            <p class="text-xs text-stone-500">{{ \App\Support\Iran\Jalali::dateTime($p->created_at) }}@if ($p->gateway_ref) · کد پیگیری <bdi dir="ltr">{{ $p->gateway_ref }}</bdi>@endif</p>
                        </div>
                        <x-ui.badge :tone="$p->status->tone()">{{ $p->status->label() }}</x-ui.badge>
                    </div>
                @empty
                    <p class="text-sm text-stone-500">پرداختی ثبت نشده است.</p>
                @endforelse
            </x-ui.card>
        </div>

        <x-ui.card title="گردش حساب" class="lg:col-span-2" padding="p-0">
            @if ($transactions->isEmpty())
                <x-ui.empty icon="document" title="هنوز تراکنشی ندارید"/>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[32rem] text-sm">
                        <thead class="bg-stone-50 text-right text-xs text-stone-500">
                            <tr><th class="px-5 py-2.5 font-semibold">زمان</th><th class="px-5 py-2.5 font-semibold">شرح</th><th class="px-5 py-2.5 font-semibold">مبلغ</th><th class="px-5 py-2.5 font-semibold">مانده</th></tr>
                        </thead>
                        <tbody class="divide-y divide-stone-100">
                            @foreach ($transactions as $tx)
                                <tr wire:key="wt-{{ $tx->id }}">
                                    <td class="px-5 py-2.5 text-stone-500">{{ \App\Support\Iran\Jalali::dateTime($tx->created_at) }}</td>
                                    <td class="px-5 py-2.5">{{ $tx->type->label() }}@if ($tx->note)<span class="block text-xs text-stone-400">{{ $tx->note }}</span>@endif</td>
                                    <td class="px-5 py-2.5 font-bold {{ $tx->amount > 0 ? 'text-emerald-700' : 'text-red-700' }}"><bdi dir="ltr">{{ $tx->amount > 0 ? '+' : '−' }}{{ fa_num(intdiv(abs($tx->amount), 10)) }}</bdi> تومان</td>
                                    <td class="px-5 py-2.5">{{ fa_money($tx->balance_after) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if ($transactions->hasPages())<div class="border-t border-stone-100 p-4">{{ $transactions->links() }}</div>@endif
            @endif
        </x-ui.card>
    </div>
</div>
