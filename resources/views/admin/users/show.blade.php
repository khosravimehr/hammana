<div>
    <a href="{{ route('admin.users.index') }}" class="mb-4 inline-flex items-center gap-1 text-sm font-semibold text-brand-700 hover:underline">
        <x-ui.icon name="arrow-left" class="size-4 rotate-180"/>بازگشت به فهرست
    </a>

    <x-ui.page-header :title="$user->fullName()" :description="'شناسه '.fa_num($user->id).' · عضو از '.fa_date($user->created_at, 'j F Y')">
        <x-ui.badge :tone="$user->status->tone()" class="text-sm">{{ $user->status->label() }}</x-ui.badge>
        @if ($canSuspend && $user->status->value !== 'deleted')
            @if ($user->isActive())
                <x-ui.button variant="danger" size="sm" icon="ban" wire:click="$set('showSuspend', true)">تعلیق حساب</x-ui.button>
            @else
                <x-ui.button size="sm" icon="refresh" wire:click="$set('showReactivate', true)">فعال‌سازی دوباره</x-ui.button>
            @endif
        @endif
    </x-ui.page-header>

    @if ($notice)
        <x-ui.alert class="mb-6" :tone="$noticeTone">{{ $notice }}</x-ui.alert>
    @endif

    @if ($user->deletion_due_at && ! $user->anonymised_at)
        <x-ui.alert tone="warning" title="درخواست حذف حساب" class="mb-6">
            عضو در {{ fa_date($user->deletion_requested_at, 'j F Y') }} درخواست حذف داده است. اطلاعات شخصی در {{ fa_date($user->deletion_due_at, 'j F Y') }} پاک می‌شود، مگر آنکه پیش از آن وارد حساب شود.
        </x-ui.alert>
    @elseif ($user->status->value === 'deactivated' && $user->deactivated_by === 'self')
        <x-ui.alert tone="info" class="mb-6">عضو حساب خود را در {{ fa_date($user->deactivated_at, 'j F Y') }} غیرفعال کرده است؛ با ورود دوباره فعال می‌شود.</x-ui.alert>
    @elseif ($user->anonymised_at)
        <x-ui.alert tone="info" class="mb-6">اطلاعات شخصی این حساب در {{ fa_date($user->anonymised_at, 'j F Y') }} پاک شد. سوابق مالی و رخدادها برای الزامات قانونی نگه داشته شده است.</x-ui.alert>
    @endif

    @if ($user->status->value === 'suspended')
        <x-ui.alert tone="danger" title="این حساب تعلیق شده است" class="mb-6">
            {{ $user->suspension_reason }}
            <span class="block text-xs opacity-80">از {{ \App\Support\Iran\Jalali::dateTime($user->suspended_at) }}</span>
        </x-ui.alert>
    @endif

    <div class="grid gap-6 xl:grid-cols-3">
        <x-ui.card title="اطلاعات حساب">
            <dl class="space-y-3 text-sm">
                <div class="flex justify-between gap-3"><dt class="text-stone-500">موبایل</dt><dd dir="ltr" class="font-semibold">{{ mask_mobile($user->mobile) }}</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-stone-500">تأیید موبایل</dt><dd>{{ $user->mobile_verified_at ? fa_date($user->mobile_verified_at) : '—' }}</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-stone-500">آخرین ورود</dt><dd>{{ $user->last_login_at ? \App\Support\Iran\Jalali::dateTime($user->last_login_at) : '—' }}</dd></div>
                @can('reports.view')
                    @php $reportCount = \App\Modules\Moderation\Models\Report::where('reported_user_id', $user->id)->count(); @endphp
                    <div class="flex justify-between gap-3"><dt class="text-stone-500">گزارش‌های تخلف درباره او</dt><dd>@if ($reportCount)<a href="{{ route('admin.reports', ['status' => 'all']) }}" class="font-semibold text-red-700 hover:underline">{{ fa_num($reportCount) }}</a>@else ۰ @endif</dd></div>
                @endcan
                <div class="flex justify-between gap-3"><dt class="text-stone-500">نقش‌ها</dt><dd class="text-left">{{ $user->roles->map(fn ($r) => $roleLabels[$r->name] ?? $r->name)->join('، ') ?: '—' }}</dd></div>
            </dl>
        </x-ui.card>

        <x-ui.card title="پذیرش قوانین" description="نسخه‌هایی که کاربر پذیرفته است.">
            @forelse ($consents as $consent)
                <div class="flex justify-between gap-3 py-1.5 text-sm">
                    <span>{{ branded_text($consent->document->title) }} <span class="text-stone-400">(نسخه {{ fa_num($consent->document->version) }})</span></span>
                    <span class="text-stone-500">{{ fa_date($consent->accepted_at) }}</span>
                </div>
            @empty
                <p class="text-sm text-stone-500">ثبت نشده است (حساب‌های سامانه از مسیر ثبت‌نام عمومی ساخته نمی‌شوند).</p>
            @endforelse
        </x-ui.card>

        @if ($canAssignRoles)
            <x-ui.card title="نقش‌های سامانه" description="فقط مدیر ارشد می‌تواند نقش‌های کارکنان را تغییر دهد.">
                <form wire:submit="saveRoles" class="space-y-3">
                    @foreach ($assignableRoles as $key => $label)
                        <label class="flex items-center gap-2.5 text-sm">
                            <input type="checkbox" value="{{ $key }}" wire:model="staffRoles" class="size-4 rounded border-stone-300 text-brand-700 focus:ring-brand-500">
                            {{ $label }}
                        </label>
                    @endforeach
                    <x-ui.button type="submit" size="sm" target="saveRoles">ذخیره نقش‌ها</x-ui.button>
                </form>
            </x-ui.card>
        @endif
    </div>

    @if ($user->isMember() && ($canRestrict || $restrictions->isNotEmpty() || $warnings->isNotEmpty()))
        <x-ui.card title="اخطارها و محدودیت‌ها" class="mt-6" description="محدودیت فقط یک امکان را می‌بندد؛ برای قطع کامل دسترسی از «تعلیق حساب» استفاده کنید.">
            @if ($canRestrict)
                <x-slot:actions>
                    <x-ui.button size="sm" variant="secondary" icon="warning" wire:click="$set('showWarn', true)">ثبت اخطار</x-ui.button>
                    <x-ui.button size="sm" variant="ghost" icon="ban" wire:click="$set('showRestrict', true)">اعمال محدودیت</x-ui.button>
                </x-slot:actions>
            @endif
            @if ($linkedReport)
                <x-ui.alert tone="info" class="mb-4">اقدام‌های این صفحه به گزارش شماره {{ fa_num($linkedReport->id) }} ({{ $linkedReport->category->label() }}) پیوند می‌خورد.</x-ui.alert>
            @endif
            <div class="grid gap-6 lg:grid-cols-2">
                <div>
                    <h3 class="mb-2 text-sm font-bold text-stone-700">محدودیت‌ها</h3>
                    @forelse ($restrictions as $r)
                        <div class="flex items-start justify-between gap-3 border-b border-stone-100 py-2.5 text-sm last:border-0" wire:key="restriction-{{ $r->id }}">
                            <div>
                                <p class="font-semibold text-stone-800">{{ $r->type->label() }}
                                    @if ($r->isActive())<x-ui.badge tone="danger">فعال</x-ui.badge>@else<x-ui.badge tone="neutral">پایان‌یافته</x-ui.badge>@endif
                                </p>
                                <p class="text-xs leading-6 text-stone-500">{{ $r->reason }}</p>
                                <p class="text-xs text-stone-400">
                                    {{ fa_date($r->created_at) }} · {{ $r->creator?->fullName() ?? '—' }} ·
                                    {{ $r->ends_at ? 'تا '.fa_date($r->ends_at, 'j F Y') : 'تا برداشتن' }}
                                    @if ($r->lifted_at) · برداشته شد {{ fa_date($r->lifted_at) }}{{ $r->lifter ? ' ('.$r->lifter->fullName().')' : '' }}@endif
                                </p>
                            </div>
                            @if ($canRestrict && $r->isActive())
                                <x-ui.button size="sm" variant="ghost" wire:click="liftRestriction({{ $r->id }})" wire:confirm="این محدودیت برداشته شود؟" target="liftRestriction">برداشتن</x-ui.button>
                            @endif
                        </div>
                    @empty
                        <p class="text-sm text-stone-500">محدودیتی ثبت نشده است.</p>
                    @endforelse
                </div>
                <div>
                    <h3 class="mb-2 text-sm font-bold text-stone-700">اخطارها</h3>
                    @forelse ($warnings as $w)
                        <div class="border-b border-stone-100 py-2.5 text-sm last:border-0" wire:key="warning-{{ $w->id }}">
                            <p class="leading-7 text-stone-800">{{ $w->message }}</p>
                            <p class="text-xs text-stone-400">{{ fa_date($w->created_at) }} · {{ $w->issuer?->fullName() ?? '—' }} · {{ $w->acknowledged_at ? 'خوانده شد '.fa_date($w->acknowledged_at) : 'هنوز خوانده نشده' }}</p>
                        </div>
                    @empty
                        <p class="text-sm text-stone-500">اخطاری ثبت نشده است.</p>
                    @endforelse
                </div>
            </div>
        </x-ui.card>

        @if ($canRestrict)
            <x-ui.modal model="showWarn" title="ثبت اخطار">
                <form id="warn-form" wire:submit="warn" class="space-y-3" novalidate>
                    <p class="text-sm leading-7 text-stone-600">این متن عیناً به عضو نمایش داده می‌شود و تا زمانی که آن را تأیید نکند در پیشخوانش می‌ماند. نام گزارش‌دهنده را ننویسید.</p>
                    <x-ui.textarea name="warnMessage" label="متن اخطار" rows="4" maxlength="1000"/>
                </form>
                <x-slot:footer>
                    <x-ui.button variant="secondary" size="sm" x-on:click="open = false">انصراف</x-ui.button>
                    <x-ui.button type="submit" form="warn-form" size="sm" target="warn">ثبت اخطار</x-ui.button>
                </x-slot:footer>
            </x-ui.modal>

            <x-ui.modal model="showRestrict" title="اعمال محدودیت">
                <form id="restrict-form" wire:submit="restrict" class="space-y-4" novalidate>
                    <fieldset class="space-y-2">
                        <legend class="mb-1 text-sm font-semibold text-stone-700">امکانی که بسته می‌شود</legend>
                        @foreach ($restrictionTypes as $type)
                            <label class="flex items-center gap-2.5 text-sm"><input type="radio" wire:model="restrictType" value="{{ $type->value }}" class="size-4 text-brand-700">{{ $type->label() }}</label>
                        @endforeach
                    </fieldset>
                    <x-ui.input name="restrictDays" label="مدت (روز، خالی = تا برداشتن دستی)" type="number" ltr min="1" max="365"/>
                    <x-ui.textarea name="restrictReason" label="دلیل (فقط برای کارکنان)" rows="2" maxlength="500"/>
                </form>
                <x-slot:footer>
                    <x-ui.button variant="secondary" size="sm" x-on:click="open = false">انصراف</x-ui.button>
                    <x-ui.button type="submit" form="restrict-form" variant="danger" size="sm" target="restrict">اعمال محدودیت</x-ui.button>
                </x-slot:footer>
            </x-ui.modal>
        @endif
    @endif

    @if ($user->isMember())
        <div class="mt-6 grid gap-6 xl:grid-cols-3">
            <x-ui.card title="پروفایل" :description="$profile?->isComplete() ? 'کامل' : 'ناقص'">
                @if ($profile)
                    <dl class="space-y-2.5 text-sm">
                        <div class="flex justify-between gap-3"><dt class="text-stone-500">جنسیت / سن</dt><dd>{{ $profile->gender?->label() ?? '—' }} · {{ $profile->age() ? fa_num($profile->age()).' سال' : '—' }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-stone-500">وضعیت تأهل</dt><dd>{{ $profile->marital_status?->label() ?? '—' }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-stone-500">محل زندگی</dt><dd>{{ $profile->city ? $profile->province->name.'، '.$profile->city->name : '—' }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-stone-500">تحصیلات / شغل</dt><dd class="text-left">{{ $profile->education?->label() ?? '—' }} · {{ $profile->occupation ?? '—' }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-stone-500">کد ملی</dt><dd dir="ltr">{{ $profile->national_id ? fa_num($profile->maskedNationalId()) : '—' }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-stone-500">نمایش عکس</dt><dd>{{ $profile->photo_visibility->label() }}</dd></div>
                    </dl>
                    @if ($missing !== [])
                        <p class="mt-4 text-xs leading-6 text-gold-800">ناقص: {{ implode('، ', $missing) }}</p>
                    @endif
                    @if ($profile->bio)
                        <p class="mt-4 border-t border-stone-100 pt-3 text-sm leading-7 text-stone-700">{{ $profile->bio }}</p>
                    @endif
                @else
                    <p class="text-sm text-stone-500">عضو هنوز پروفایل را شروع نکرده است.</p>
                @endif
            </x-ui.card>

            <x-ui.card title="عکس پروفایل">
                <div class="flex gap-4">
                    @foreach (array_filter(['تأییدشده' => $currentPhoto, 'در انتظار بررسی' => $pendingPhoto]) as $caption => $photo)
                        <figure class="w-28 space-y-1.5">
                            <img src="{{ $photo->url('thumb') }}" alt="{{ $caption }}" class="aspect-square w-full rounded-xl object-cover">
                            <figcaption class="text-xs text-stone-500">{{ $caption }}</figcaption>
                        </figure>
                    @endforeach
                    @if (! $currentPhoto && ! $pendingPhoto)
                        <p class="text-sm text-stone-500">عکسی ثبت نشده است.</p>
                    @endif
                </div>
                @if ($pendingPhoto)
                    @can('photos.moderate')
                        <a href="{{ route('admin.photos') }}" class="mt-4 inline-block text-sm font-semibold text-brand-700 hover:underline">رفتن به صف بررسی عکس‌ها</a>
                    @endcan
                @endif
            </x-ui.card>

            @if ($identity)
                <x-ui.card title="احراز هویت">
                    <div class="space-y-4">
                        @foreach ($identity as $key => $state)
                            <div class="rounded-xl border border-stone-200 p-3.5" wire:key="id-{{ $key }}">
                                <div class="flex items-center justify-between gap-2">
                                    <p class="text-sm font-semibold text-stone-800">{{ $state->service->label() }}</p>
                                    <x-ui.badge :tone="$state->status->tone()">{{ $state->awaitingReview() ? 'در انتظار بررسی مدیر' : $state->status->label() }}</x-ui.badge>
                                </div>
                                <dl class="mt-2 space-y-1 text-xs text-stone-500">
                                    @if ($state->status->value === 'pending' && ! $state->awaitingReview())
                                        <div wire:poll.5s>در حال دریافت نتیجه سرویس…</div>
                                    @elseif ($state->result_code && ! $state->awaitingReview())
                                        <div>کد نتیجه: <span dir="ltr" class="font-mono">{{ $state->result_code }}</span></div>
                                    @endif
                                    @if ($state->provider_reference)<div>شناسه پیگیری: <span dir="ltr" class="font-mono">{{ $state->provider_reference }}</span></div>@endif
                                    @if ($state->checked_at)<div>آخرین بررسی: {{ \App\Support\Iran\Jalali::dateTime($state->checked_at) }}</div>@endif
                                    @if ($state->next_retry_at)<div>تلاش خودکار بعدی: {{ \App\Support\Iran\Jalali::dateTime($state->next_retry_at) }}</div>@endif
                                    @if ($state->override_reason)<div class="text-gold-800">دلیل بررسی دستی: {{ $state->override_reason }}</div>@endif
                                </dl>
                                <div class="mt-3 flex flex-wrap gap-2">
                                    @if ($key === 'B' && ! $identity['A']->isVerified())
                                        <p class="text-xs text-stone-500">ابتدا کد ملی و تاریخ تولد را تأیید کنید.</p>
                                    @elseif ($state->awaitingReview() || (! $state->isVerified() && $state->status->value !== 'pending'))
                                        @can('identity.retry')
                                            @if ($identityProviders[$key])
                                                <x-ui.button size="sm" variant="secondary" icon="refresh" wire:click="lookupIdentity('{{ $key }}')" wire:confirm="استعلام مستقیم فقط برای این مرحله انجام شود؟" target="lookupIdentity">
                                                    {{ $key === 'A' ? 'استعلام کد ملی و تاریخ تولد' : 'استعلام مالکیت موبایل از شاهکار' }}{{ $identityProviders[$key] === 'fake' ? ' (آزمایشی)' : '' }}
                                                </x-ui.button>
                                            @else
                                                <p class="text-xs text-stone-500">سرویس این مرحله پیکربندی نشده است.</p>
                                            @endif
                                        @endcan
                                        @can('identity.override')
                                            <x-ui.button size="sm" variant="ghost" wire:click="openOverride('{{ $key }}')">ثبت نتیجه بررسی دستی</x-ui.button>
                                        @endcan
                                    @endif
                                </div>
                            </div>
                        @endforeach
                        @can('identity.override')
                            @if ($identity['A']->status->value !== 'unverified' || $identity['B']->status->value !== 'unverified')
                                <button type="button" wire:click="$set('showIdentityReset', true)" class="text-sm font-semibold text-red-700 hover:underline">بازنشانی احراز هویت (باز کردن قفل اطلاعات هویتی)</button>
                            @endif
                        @endcan
                    </div>
                    @if ($identityAttempts->isNotEmpty())
                        <details class="mt-4 border-t border-stone-100 pt-3 text-xs text-stone-600">
                            <summary class="cursor-pointer font-semibold">آخرین استعلام‌ها</summary>
                            <ul class="mt-2 space-y-1.5">
                                @foreach ($identityAttempts as $attempt)
                                    <li>{{ $attempt->service->value }} · {{ $attempt->triggerLabel() }} · <span dir="ltr">{{ $attempt->outcome }}{{ $attempt->result_code ? ' ('.$attempt->result_code.')' : '' }}</span> · {{ \App\Support\Iran\Jalali::dateTime($attempt->created_at) }}</li>
                                @endforeach
                            </ul>
                        </details>
                    @endif
                </x-ui.card>
            @endif
        </div>
    @endif

    @if ($money)
        <x-ui.card title="عضویت و کیف پول" class="mt-6">
            <x-slot:actions>
                @can('membership.manage')<x-ui.button size="sm" variant="secondary" wire:click="$set('showDays', true)">افزودن روز عضویت</x-ui.button>@endcan
                @can('payments.refund')<x-ui.button size="sm" variant="ghost" wire:click="$set('showWithdrawal', true)">ثبت برداشت</x-ui.button>@endcan
            </x-slot:actions>
            <dl class="grid gap-3 text-sm sm:grid-cols-3">
                <div><dt class="text-stone-500">عضویت</dt><dd class="font-semibold {{ $money['active'] ? 'text-emerald-700' : 'text-stone-700' }}">{{ $money['active'] ? 'فعال' : 'غیرفعال' }}</dd></div>
                <div><dt class="text-stone-500">پایان عضویت</dt><dd class="font-semibold">{{ $money['endsAt'] ? fa_date($money['endsAt'], 'j F Y') : '—' }}</dd></div>
                <div><dt class="text-stone-500">موجودی کیف پول</dt><dd class="font-semibold">{{ fa_money($money['balance']) }}</dd></div>
            </dl>
        </x-ui.card>

        @can('membership.manage')
            <x-ui.modal model="showDays" title="افزودن روز عضویت">
                <form id="days-form" wire:submit="grantMembershipDays" class="space-y-4" novalidate>
                    <x-ui.input name="grantDays" label="تعداد روز" type="number" ltr min="1" max="365"/>
                    <x-ui.textarea name="moneyNote" label="دلیل" rows="2" maxlength="300"/>
                </form>
                <x-slot:footer>
                    <x-ui.button variant="secondary" size="sm" x-on:click="open = false">انصراف</x-ui.button>
                    <x-ui.button type="submit" form="days-form" size="sm" target="grantMembershipDays">ثبت</x-ui.button>
                </x-slot:footer>
            </x-ui.modal>
        @endcan
        @can('payments.refund')
            <x-ui.modal model="showWithdrawal" title="ثبت برداشت به حساب بانکی">
                <form id="withdraw-form" wire:submit="recordWithdrawal" class="space-y-4" novalidate>
                    <p class="text-sm leading-7 text-stone-600">برداشت نقدی خودکار وجود ندارد. پس از واریز بانکی به حساب عضو، آن را اینجا ثبت کنید تا از کیف پول کسر شود.</p>
                    <x-ui.input name="withdrawToman" label="مبلغ (تومان)" ltr inputmode="numeric"/>
                    <x-ui.textarea name="moneyNote" label="شرح (شماره پیگیری واریز بانکی)" rows="2" maxlength="500"/>
                </form>
                <x-slot:footer>
                    <x-ui.button variant="secondary" size="sm" x-on:click="open = false">انصراف</x-ui.button>
                    <x-ui.button type="submit" form="withdraw-form" size="sm" variant="danger" target="recordWithdrawal">ثبت برداشت</x-ui.button>
                </x-slot:footer>
            </x-ui.modal>
        @endcan
    @endif

    @if ($credits)
        <x-ui.card title="اعتبار معرفی" class="mt-6">
            <x-slot:actions>
                <span class="text-sm text-stone-600">قابل استفاده: <span class="text-lg font-extrabold text-brand-800">{{ fa_num($credits['available']) }}</span></span>
                @can('credits.adjust')
                    <x-ui.button size="sm" variant="secondary" wire:click="$set('showCredits', true)">اصلاح دستی</x-ui.button>
                @endcan
                @can('introductions.view')
                    <x-ui.button size="sm" variant="ghost" :href="route('admin.introductions', ['user' => $user->id])">درخواست‌های آشنایی</x-ui.button>
                @endcan
            </x-slot:actions>
            @forelse ($credits['transactions'] as $tx)
                <div class="flex items-center justify-between gap-3 border-b border-stone-100 py-2 text-sm last:border-0">
                    <span>{{ $tx->type->label() }} @if ($tx->note)<span class="text-xs text-stone-500">· {{ $tx->note }}</span>@endif @if ($tx->actor && $tx->actor_id !== $user->id)<span class="text-xs text-stone-400">· {{ $tx->actor->fullName() }}</span>@endif</span>
                    <span class="flex items-center gap-4"><span class="font-bold {{ $tx->amount > 0 ? 'text-emerald-700' : 'text-red-700' }}" dir="ltr">{{ $tx->amount > 0 ? '+' : '−' }}{{ fa_num(abs($tx->amount)) }}</span><span class="text-xs text-stone-500">{{ fa_date($tx->created_at) }}</span></span>
                </div>
            @empty
                <p class="text-sm text-stone-500">تراکنشی ثبت نشده است.</p>
            @endforelse
        </x-ui.card>

        @can('credits.adjust')
            <x-ui.modal model="showCredits" title="اصلاح دستی اعتبار">
                <form id="credit-form" wire:submit="adjustCredits" class="space-y-4" novalidate>
                    <div class="flex gap-4 text-sm">
                        <label class="flex items-center gap-2"><input type="radio" wire:model.live="creditMode" value="grant" class="size-4 text-brand-700">افزودن اعتبار</label>
                        <label class="flex items-center gap-2"><input type="radio" wire:model.live="creditMode" value="deduct" class="size-4 text-brand-700">کسر اعتبار</label>
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <x-ui.input name="creditAmount" label="تعداد" type="number" ltr min="1" max="100"/>
                        @if ($creditMode === 'grant')
                            <x-ui.input name="creditDays" label="مدت اعتبار (روز، خالی = بدون انقضا)" type="number" ltr/>
                        @endif
                    </div>
                    <x-ui.textarea name="creditNote" label="دلیل (در دفتر اعتبار و سابقه رخدادها ثبت می‌شود)" rows="2" maxlength="300"/>
                </form>
                <x-slot:footer>
                    <x-ui.button variant="secondary" size="sm" x-on:click="open = false">انصراف</x-ui.button>
                    <x-ui.button type="submit" form="credit-form" size="sm" target="adjustCredits">ثبت</x-ui.button>
                </x-slot:footer>
            </x-ui.modal>
        @endcan
    @endif

    @can('identity.override')
        <x-ui.modal model="showOverride" title="بررسی دستی احراز هویت">
            <form id="override-form" wire:submit="overrideIdentity" class="space-y-3">
                <p class="font-bold">{{ $overrideService === 'A' ? 'تطبیق کد ملی و تاریخ تولد' : 'تطبیق مالکیت موبایل با کد ملی (شاهکار)' }}</p>
                <p class="text-sm leading-7 text-stone-600">نتیجه بررسی خارج از سامانه را ثبت کنید. کد ملی و شماره موبایل را در توضیحات ننویسید.</p>
                    <label for="review-result">نتیجه بررسی</label>
                    <select id="review-result" wire:model="reviewResult" class="field">
                        <option value="">انتخاب کنید</option>
                        <option value="approve">تأیید</option>
                        <option value="reject">رد درخواست</option>
                    </select>
                    @error('reviewResult')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
                <label for="override-reason" class="block text-sm font-semibold text-stone-700">دلیل</label>
                <textarea id="override-reason" wire:model="identityReason" rows="3" class="field @error('identityReason') field-invalid @enderror"></textarea>
                @error('identityReason')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
            </form>
            <x-slot:footer>
                <x-ui.button variant="secondary" size="sm" x-on:click="open = false">انصراف</x-ui.button>
                <x-ui.button type="submit" form="override-form" size="sm" target="overrideIdentity">ثبت نتیجه</x-ui.button>
            </x-slot:footer>
        </x-ui.modal>

        <x-ui.modal model="showIdentityReset" title="بازنشانی احراز هویت">
            <form id="identity-reset-form" wire:submit="resetIdentity" class="space-y-3">
                <p class="text-sm leading-7 text-stone-600">هر دو مرحله به «انجام نشده» برمی‌گردد و عضو می‌تواند نام، تاریخ تولد و کد ملی را اصلاح کند. تا احراز دوباره، ارسال درخواست آشنایی ممکن نیست.</p>
                <label for="identity-reset-reason" class="block text-sm font-semibold text-stone-700">دلیل</label>
                <textarea id="identity-reset-reason" wire:model="identityReason" rows="3" class="field @error('identityReason') field-invalid @enderror"></textarea>
                @error('identityReason')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
            </form>
            <x-slot:footer>
                <x-ui.button variant="secondary" size="sm" x-on:click="open = false">انصراف</x-ui.button>
                <x-ui.button type="submit" form="identity-reset-form" variant="danger" size="sm" target="resetIdentity">بازنشانی</x-ui.button>
            </x-slot:footer>
        </x-ui.modal>
    @endcan

    @can('audit.view')
        <x-ui.card title="سابقه رخدادها" class="mt-6" padding="p-0">
            @include('admin.partials.audit-table', ['logs' => $history])
        </x-ui.card>
    @endcan

    @if ($canSuspend)
        <x-ui.modal model="showSuspend" title="تعلیق حساب {{ $user->fullName() }}">
            <form id="suspend-form" wire:submit="suspend" class="space-y-3">
                <p class="text-sm leading-7 text-stone-600">با تعلیق، کاربر از همه دستگاه‌ها خارج می‌شود و تا فعال‌سازی دوباره نمی‌تواند وارد شود. دلیل تعلیق در سابقه رخدادها ثبت می‌شود.</p>
                <label for="suspend-reason" class="block text-sm font-semibold text-stone-700">دلیل تعلیق</label>
                <textarea id="suspend-reason" wire:model="reason" rows="3" class="field @error('reason') field-invalid @enderror"></textarea>
                @error('reason')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
            </form>
            <x-slot:footer>
                <x-ui.button variant="secondary" size="sm" x-on:click="open = false">انصراف</x-ui.button>
                <x-ui.button type="submit" form="suspend-form" variant="danger" size="sm" target="suspend">تعلیق حساب</x-ui.button>
            </x-slot:footer>
        </x-ui.modal>

        <x-ui.modal model="showReactivate" title="فعال‌سازی دوباره حساب">
            <form id="reactivate-form" wire:submit="reactivate" class="space-y-3">
                <label for="reactivate-note" class="block text-sm font-semibold text-stone-700">یادداشت (اختیاری)</label>
                <textarea id="reactivate-note" wire:model="note" rows="2" class="field"></textarea>
            </form>
            <x-slot:footer>
                <x-ui.button variant="secondary" size="sm" x-on:click="open = false">انصراف</x-ui.button>
                <x-ui.button type="submit" form="reactivate-form" size="sm" target="reactivate">فعال‌سازی</x-ui.button>
            </x-slot:footer>
        </x-ui.modal>
    @endif
</div>
