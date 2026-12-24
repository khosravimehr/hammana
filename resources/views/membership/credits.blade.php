<div>
    <x-ui.page-header title="اعتبار من" description="هر ارسال یا پذیرش درخواست آشنایی یک اعتبار معرفی مصرف می‌کند. دیدن پروفایل‌ها رایگان است."/>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6">
            <x-ui.stat label="اعتبار قابل استفاده" :value="fa_num($available)" icon="heart" tone="gold"/>

            <x-ui.card title="انتقال اعتبار معرفی">
                <div data-no-draft class="space-y-3 text-sm leading-7">
                    @if ($transferNotice)
                        <x-ui.alert tone="success">{{ $transferNotice }}</x-ui.alert>
                    @endif
                    @if ($pendingTransfer)
                        <form wire:submit="confirmTransfer" wire:key="confirm-credit-transfer" class="space-y-4">
                            <p>انتقال <strong>{{ fa_num($pendingTransfer['amount']) }} اعتبار</strong> به شماره <bdi dir="ltr">{{ $pendingTransfer['mobile'] }}</bdi></p>
                            <p>کد تأیید به موبایل خودتان ارسال شد. شماره گیرنده را بررسی کنید. انتقال پس از تأیید قابل لغو نیست.</p>
                            <x-ui.input name="transferCode" label="کد تأیید پیامکی" type="password" inputmode="numeric" autocomplete="one-time-code" maxlength="6" ltr/>
                            <x-ui.button type="submit" target="confirmTransfer" block>تأیید و انتقال اعتبار</x-ui.button>
                            <x-ui.button type="button" variant="secondary" wire:click="cancelTransfer" block>انصراف یا تغییر اطلاعات</x-ui.button>
                        </form>
                    @else
                        <form wire:submit="requestTransfer" wire:key="request-credit-transfer" class="space-y-4" novalidate>
                            <p>اعتبارهای نزدیک‌تر به انقضا زودتر منتقل می‌شوند. تاریخ انقضا تغییر نمی‌کند. موجودی کیف پول و روزهای عضویت منتقل نمی‌شوند.</p>
                            <x-ui.input name="recipientMobile" label="شماره موبایل گیرنده" type="tel" autocomplete="off" ltr/>
                            <x-ui.input name="transferAmount" label="تعداد اعتبار" inputmode="numeric" ltr/>
                            <x-ui.button type="submit" target="requestTransfer" block :disabled="$available < 1">دریافت کد تأیید انتقال</x-ui.button>
                        </form>
                    @endif
                </div>
            </x-ui.card>

            <x-ui.card title="پاداش دعوت از دوستان">
                <div class="space-y-2 text-sm leading-7 text-stone-700">
                    <p>مجموع پاداش‌های دریافتی</p>
                    <p class="font-bold text-brand-800">{{ fa_num($rewardDays) }} روز عضویت و {{ fa_num($rewardCredits) }} اعتبار معرفی</p>
                    @if ($membershipEnd)
                        <p>پایان عضویت فعلی: {{ fa_date($membershipEnd, 'j F Y') }}</p>
                    @endif
                    <p>@include('referrals.reward-terms')</p>
                    <a href="{{ route('referrals') }}" class="font-semibold text-brand-700 underline">دعوت از دوستان و پیگیری دعوت‌ها</a>
                </div>
            </x-ui.card>

            <x-ui.card title="اعتبارهای شما">
                @forelse ($lots as $lot)
                    <div class="flex items-center justify-between gap-3 border-b border-stone-100 py-2.5 text-sm last:border-0">
                        <div>
                            <p class="font-semibold text-stone-800">{{ $lot->kind->label() }}</p>
                            <p class="text-xs text-stone-500">{{ $lot->expires_at ? 'معتبر تا '.fa_date($lot->expires_at, 'j F Y') : 'بدون تاریخ انقضا' }}</p>
                        </div>
                        <span class="text-lg font-extrabold text-brand-800">{{ fa_num($lot->remaining) }}</span>
                    </div>
                @empty
                    <p class="text-sm text-stone-500">اعتبار فعالی ندارید.</p>
                @endforelse
                <p class="mt-3 text-xs leading-6 text-stone-500">اعتبارهایی که زودتر منقضی می‌شوند زودتر مصرف می‌شوند.</p>
            </x-ui.card>

            <x-ui.card title="چطور اعتبار بگیرم؟">
                <ul class="space-y-2 text-sm leading-7 text-stone-600">
                    <li>• اعضای تازه در دوره آزمایشی {{ fa_num((int) setting('membership.trial_credits')) }} اعتبار رایگان دریافت می‌کنند.</li>
                    <li>• اگر درخواست شما بی‌پاسخ بماند یا آن را لغو کنید، اعتبارش برمی‌گردد.</li>
                    <li>• با <a href="{{ route('membership') }}" class="font-semibold text-brand-700 underline">خرید بسته عضویت</a>، روزهای عضویت و اعتبار معرفی تازه می‌گیرید.</li>
                </ul>
            </x-ui.card>
        </div>

        <x-ui.card title="تاریخچه اعتبار" class="lg:col-span-2" padding="p-0">
            @if ($transactions->isEmpty())
                <x-ui.empty icon="document" title="هنوز تراکنشی ثبت نشده است"/>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[32rem] text-sm">
                        <thead class="bg-stone-50 text-right text-xs text-stone-500">
                            <tr>
                                <th class="px-5 py-2.5 font-semibold">زمان</th>
                                <th class="px-5 py-2.5 font-semibold">شرح</th>
                                <th class="px-5 py-2.5 font-semibold">تغییر</th>
                                <th class="px-5 py-2.5 font-semibold">مانده</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-stone-100">
                            @foreach ($transactions as $tx)
                                <tr wire:key="tx-{{ $tx->id }}">
                                    <td class="px-5 py-2.5 text-stone-500">{{ \App\Support\Iran\Jalali::dateTime($tx->created_at) }}</td>
                                    <td class="px-5 py-2.5">
                                        {{ $tx->type->label() }}
                                        @if ($tx->reference_type === 'introduction')<span class="text-stone-500">· درخواست آشنایی</span>@endif
                                        @if ($tx->type->value === 'grant' && $tx->lot)<span class="text-stone-500">· {{ $tx->lot->kind->label() }}</span>@endif
                                        @if ($tx->note && $tx->type->value !== 'refund')<span class="block text-xs text-stone-400">{{ $tx->note }}</span>@endif
                                    </td>
                                    <td class="px-5 py-2.5 font-bold {{ $tx->amount > 0 ? 'text-emerald-700' : 'text-red-700' }}" dir="ltr">{{ $tx->amount > 0 ? '+' : '−' }}{{ fa_num(abs($tx->amount)) }}</td>
                                    <td class="px-5 py-2.5">{{ fa_num($tx->balance_after) }}</td>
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
