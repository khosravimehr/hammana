<div>
    <x-ui.page-header title="عضویت" description="دیدن پروفایل‌ها همیشه رایگان است. برای ارسال و پذیرش درخواست آشنایی، عضویت فعال و اعتبار معرفی لازم است."/>

    @if ($notice)
        <x-ui.alert :tone="$noticeTone" class="mb-6">{{ $notice }}</x-ui.alert>
    @endif

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <section @class(['card p-6', 'ring-2 ring-emerald-200' => $active])>
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <p class="text-sm text-stone-500">وضعیت عضویت</p>
                        @if ($active)
                            <p class="mt-1 text-2xl font-extrabold text-emerald-700">فعال {{ $source === 'trial' ? '(دوره آزمایشی)' : '' }}</p>
                            <p class="mt-1 text-sm text-stone-600">تا {{ fa_date($endsAt, 'j F Y') }} — {{ fa_num((int) ceil(now()->diffInDays($endsAt, true))) }} روز مانده</p>
                        @else
                            <p class="mt-1 text-2xl font-extrabold text-stone-700">غیرفعال</p>
                            <p class="mt-1 text-sm text-stone-600">با تهیه بسته عضویت می‌توانید درخواست آشنایی بفرستید و بپذیرید.</p>
                        @endif
                    </div>
                    <div class="flex gap-6 text-center">
                        <div><p class="text-2xl font-extrabold text-brand-800">{{ fa_num($credits) }}</p><p class="text-xs text-stone-500">اعتبار معرفی</p></div>
                        <div><p class="text-lg font-extrabold text-brand-800">{{ fa_money($balance) }}</p><p class="text-xs text-stone-500">کیف پول</p></div>
                    </div>
                </div>
            </section>

            @if ($package)
                <section class="card overflow-hidden">
                    <div class="bg-brand-800 px-6 py-5 text-white">
                        <p class="text-sm text-brand-200">بسته عضویت هم‌مانا</p>
                        <p class="mt-1 text-2xl font-extrabold">{{ $package->title }}</p>
                    </div>
                    <div class="grid gap-6 p-6 sm:grid-cols-[1fr_auto] sm:items-center">
                        <ul class="space-y-2 text-sm text-stone-700">
                            <li class="flex items-center gap-2"><x-ui.icon name="check-circle" class="size-5 text-emerald-600"/>{{ fa_num($package->validity_days) }} روز عضویت فعال</li>
                            <li class="flex items-center gap-2"><x-ui.icon name="check-circle" class="size-5 text-emerald-600"/>{{ fa_num($package->credits) }} اعتبار معرفی {{ $package->credits_expire ? '(معتبر تا پایان همین دوره)' : '(بدون انقضا)' }}</li>
                            <li class="flex items-center gap-2"><x-ui.icon name="check-circle" class="size-5 text-emerald-600"/>اگر عضویت فعال دارید، روزهای تازه به انتهای آن اضافه می‌شود</li>
                        </ul>
                        <div class="text-center">
                            <p class="text-3xl font-extrabold text-stone-900">{{ fa_money($package->price_rial) }}</p>
                            <x-ui.button variant="gold" size="lg" class="mt-3" wire:click="$set('showBuy', true)">خرید بسته</x-ui.button>
                        </div>
                    </div>
                </section>
            @else
                <x-ui.card><x-ui.empty icon="sparkles" title="فعلاً بسته‌ای برای فروش فعال نیست"/></x-ui.card>
            @endif
        </div>

        <div class="space-y-6">
            <x-ui.card title="دوره‌های عضویت">
                @forelse ($periods as $p)
                    <div @class(['border-b border-stone-100 py-2 text-sm last:border-0', 'opacity-50 line-through' => $p->revoked_at])>
                        <p class="font-semibold text-stone-800">{{ $p->sourceLabel() }}</p>
                        <p class="text-xs text-stone-500">{{ fa_date($p->starts_at) }} تا {{ fa_date($p->ends_at) }}</p>
                    </div>
                @empty
                    <p class="text-sm text-stone-500">هنوز دوره‌ای ندارید.</p>
                @endforelse
            </x-ui.card>
            <x-ui.card title="راه‌های دیگر">
                <p class="text-sm leading-7 text-stone-600">@include('referrals.reward-terms')
                    <a href="{{ route('referrals') }}" class="font-semibold text-brand-700 underline">دعوت از دوستان</a>
                </p>
            </x-ui.card>
        </div>
    </div>

    @if ($package)
        <x-ui.modal model="showBuy" title="خرید {{ $package->title }}">
            <dl class="space-y-2 text-sm">
                <div class="flex justify-between"><dt class="text-stone-500">قیمت بسته</dt><dd class="font-bold">{{ fa_money($package->price_rial) }}</dd></div>
                <div class="flex justify-between"><dt class="text-stone-500">موجودی کیف پول</dt><dd>{{ fa_money($balance) }}</dd></div>
                @if ($balance < $package->price_rial)
                    <div class="flex justify-between border-t border-stone-100 pt-2"><dt class="font-semibold text-stone-700">پرداخت از درگاه</dt><dd class="font-extrabold text-brand-800">{{ fa_money(max($package->price_rial - $balance, 10000)) }}</dd></div>
                @endif
            </dl>
            <p class="mt-4 text-sm leading-7 text-stone-600">
                @if ($balance >= $package->price_rial)
                    مبلغ از کیف پول شما کسر و بسته بلافاصله فعال می‌شود.
                @else
                    موجودی کیف پول کافی نیست؛ باقی‌مانده را در درگاه بانکی پرداخت می‌کنید و پس از تأیید بانک، بسته خودکار فعال می‌شود.
                @endif
            </p>
            <x-slot:footer>
                <x-ui.button variant="secondary" size="sm" x-on:click="open = false">انصراف</x-ui.button>
                <x-ui.button size="sm" variant="gold" wire:click="buy" target="buy">{{ $balance >= $package->price_rial ? 'پرداخت از کیف پول' : 'رفتن به درگاه پرداخت' }}</x-ui.button>
            </x-slot:footer>
        </x-ui.modal>
    @endif
</div>
