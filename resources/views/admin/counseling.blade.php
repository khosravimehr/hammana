<div>
    <x-ui.page-header title="مراکز مشاوره" description="بررسی درخواست مراکز و مشاوران، نوبت‌ها، مدارک لازم و ارجاع اعضا. یادداشت‌های مشاور فقط برای مشاوران همان پرونده قابل مشاهده است.">
        @if ($canManage)
            <x-ui.button size="sm" variant="secondary" icon="plus" wire:click="openCreate">ثبت مرکز</x-ui.button>
            <x-ui.button size="sm" icon="arrow-left" wire:click="newReferral">ارجاع عضو</x-ui.button>
        @endif
    </x-ui.page-header>

    @if ($notice)<x-ui.alert tone="success" class="mb-6">{{ $notice }}</x-ui.alert>@endif

    @php
        $pendingCenters = ($centerCounts['submitted'] ?? 0) + ($centerCounts['under_review'] ?? 0);
        $pendingCounselors = ($counselorCounts['submitted'] ?? 0) + ($counselorCounts['under_review'] ?? 0);
    @endphp
    <div class="mb-5 flex flex-wrap gap-2" role="tablist">
        @foreach (['centers' => ['مراکز', $pendingCenters], 'counselors' => ['مشاوران', $pendingCounselors], 'appointments' => ['نوبت‌ها', 0], 'documents' => ['مدارک لازم', 0], 'cases' => ['ارجاع‌ها و پرونده‌ها', 0]] as $key => [$label, $badge])
            <button type="button" role="tab" wire:click="$set('tab', '{{ $key }}')" aria-selected="{{ $tab === $key ? 'true' : 'false' }}" @class([
                'rounded-xl px-4 py-2 text-sm font-semibold transition',
                'bg-brand-700 text-white' => $tab === $key,
                'bg-white text-stone-600 ring-1 ring-stone-200 hover:text-stone-900' => $tab !== $key,
            ])>{{ $label }}@if ($badge)<span class="ms-1 rounded-full bg-gold-400 px-1.5 text-xs text-stone-900" title="در انتظار بررسی">{{ fa_num($badge) }}</span>@endif</button>
        @endforeach
    </div>

    @if (in_array($tab, ['centers', 'counselors'], true))
        @php $counts = $tab === 'centers' ? $centerCounts : $counselorCounts; @endphp
        <div class="mb-4 flex flex-wrap items-end gap-3">
            <div class="w-56">
                <x-ui.select name="status" label="وضعیت" live placeholder="همه"
                    :options="['pending' => 'در انتظار بررسی ('.fa_num(($counts['submitted'] ?? 0) + ($counts['under_review'] ?? 0)).')'] + collect($statuses)->mapWithKeys(fn ($s) => [$s->value => $s->label().' ('.fa_num($counts[$s->value] ?? 0).')'])->all()"/>
            </div>
            <div class="w-64"><x-ui.input name="q" :label="$tab === 'centers' ? 'جست‌وجوی نام یا شماره پروانه' : 'جست‌وجوی نام یا شماره پروانه مشاور'" live/></div>
        </div>
    @elseif ($tab === 'appointments')
        <div class="mb-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <x-ui.select name="center" label="مرکز" :options="$centerOptions" placeholder="همه مراکز" live/>
            <x-ui.select name="method" label="روش" :options="collect($methods)->mapWithKeys(fn ($m) => [$m->value => $m->label()])->all()" placeholder="همه" live/>
            <x-ui.select name="status" label="وضعیت" :options="collect($appointmentStatuses)->mapWithKeys(fn ($s) => [$s->value => $s->label()])->all()" placeholder="همه" live/>
            <x-ui.input name="date" label="تاریخ (مثلاً ۱۴۰۵/۰۹/۱۵)" ltr live/>
        </div>
    @endif

    @if ($tab === 'centers')
        <x-ui.card padding="p-0">
            @forelse ($centers as $c)
                <a href="{{ route('admin.counseling.center', $c) }}" class="flex flex-wrap items-center justify-between gap-3 border-b border-stone-100 px-5 py-3 last:border-0 hover:bg-stone-50" wire:key="ce-{{ $c->id }}">
                    <div class="min-w-0">
                        <p class="font-semibold text-stone-900">{{ $c->name }}</p>
                        <p class="text-xs text-stone-500">{{ $c->city?->name ?? 'شهر ثبت نشده' }} · {{ fa_num($c->counselors_count) }} مشاور@if ($c->license_no) · پروانه <span dir="ltr">{{ fa_num($c->license_no) }}</span>@endif · {{ $c->source === 'admin' ? 'ثبت توسط مدیر' : 'ثبت‌نام مرکز' }}@if ($c->submitted_at) · ارسال {{ fa_date($c->submitted_at) }}@endif</p>
                    </div>
                    <div class="flex items-center gap-2">
                        @if ($c->licenseExpired())<x-ui.badge tone="danger">پروانه منقضی</x-ui.badge>@endif
                        <x-ui.badge :tone="$c->status->tone()">{{ $c->status->label() }}</x-ui.badge>
                    </div>
                </a>
            @empty
                <div class="p-5"><x-ui.empty icon="users" title="مرکزی با این مشخصات نیست"/></div>
            @endforelse
        </x-ui.card>
        @if ($centers->hasPages())<div class="mt-4">{{ $centers->links() }}</div>@endif

    @elseif ($tab === 'counselors')
        <x-ui.card padding="p-0">
            @forelse ($counselors as $c)
                <a href="{{ route('admin.counseling.counselor', $c) }}" class="flex flex-wrap items-center justify-between gap-3 border-b border-stone-100 px-5 py-3 last:border-0 hover:bg-stone-50" wire:key="co-{{ $c->id }}">
                    <div class="min-w-0">
                        <p class="font-semibold text-stone-900">{{ $c->displayName() }}</p>
                        <p class="text-xs text-stone-500">{{ $c->center->name }}@if ($c->license_no) · پروانه <span dir="ltr">{{ fa_num($c->license_no) }}</span>@endif @unless ($c->is_active) · غیرفعال توسط مرکز @endunless</p>
                    </div>
                    <div class="flex items-center gap-2">
                        @if ($c->licenseExpired())<x-ui.badge tone="danger">پروانه منقضی</x-ui.badge>@endif
                        <x-ui.badge :tone="$c->status->tone()">{{ $c->status->label() }}</x-ui.badge>
                    </div>
                </a>
            @empty
                <div class="p-5"><x-ui.empty icon="users" title="مشاوری با این مشخصات نیست"/></div>
            @endforelse
        </x-ui.card>
        @if ($counselors->hasPages())<div class="mt-4">{{ $counselors->links() }}</div>@endif

    @elseif ($tab === 'appointments')
        <x-ui.card padding="p-0">
            @forelse ($appointments as $a)
                <div class="flex flex-wrap items-start justify-between gap-3 border-b border-stone-100 px-5 py-3 last:border-0" wire:key="ap-{{ $a->id }}">
                    <div class="min-w-0">
                        <p class="font-semibold text-stone-900">{{ $a->when() }} · {{ $a->method->label() }}</p>
                        <p class="text-xs text-stone-500">{{ $a->center->name }} · {{ $a->counselor->displayName() }} · عضو #{{ fa_num($a->member_id) }}</p>
                        @if ($a->cancel_reason)<p class="text-xs text-stone-500">دلیل: {{ $a->cancel_reason }}</p>@endif
                    </div>
                    <div class="flex items-center gap-2">
                        <x-ui.badge :tone="$a->status->tone()">{{ $a->status->label() }}</x-ui.badge>
                        @if ($canManage && $a->status->isActive() && $a->ends_at->isFuture())
                            <x-ui.button size="sm" variant="ghost" class="text-red-700" wire:click="askCancel({{ $a->id }})">لغو</x-ui.button>
                        @endif
                    </div>
                </div>
            @empty
                <div class="p-5"><x-ui.empty icon="clock" title="نوبتی با این مشخصات نیست"/></div>
            @endforelse
        </x-ui.card>
        @if ($appointments->hasPages())<div class="mt-4">{{ $appointments->links() }}</div>@endif

    @elseif ($tab === 'documents')
        <div class="grid gap-5 lg:grid-cols-2">
            @foreach (['center' => 'مدارک مرکز', 'counselor' => 'مدارک مشاور'] as $key => $title)
                <x-ui.card>
                    <div class="mb-3 flex items-center justify-between gap-2">
                        <h2 class="font-bold text-stone-900">{{ $title }}</h2>
                        @if ($canManage)<x-ui.button size="sm" variant="secondary" icon="plus" wire:click="editType(null, '{{ $key }}')">افزودن</x-ui.button>@endif
                    </div>
                    <ul class="divide-y divide-stone-100">
                        @forelse ($types[$key] ?? [] as $t)
                            <li class="flex items-center justify-between gap-3 py-2.5" wire:key="dt-{{ $t->id }}">
                                <div class="min-w-0">
                                    <p class="font-semibold text-stone-800">{{ $t->title }}</p>
                                    <p class="text-xs text-stone-500">{{ $t->is_required ? 'الزامی' : 'اختیاری' }}{{ $t->is_active ? '' : ' · غیرفعال' }}@if ($t->description) · {{ \Illuminate\Support\Str::limit($t->description, 60) }}@endif</p>
                                </div>
                                @if ($canManage)<x-ui.button size="sm" variant="ghost" icon="pencil" wire:click="editType({{ $t->id }})">ویرایش</x-ui.button>@endif
                            </li>
                        @empty
                            <li class="py-2 text-sm text-stone-500">مدرکی تعریف نشده است.</li>
                        @endforelse
                    </ul>
                </x-ui.card>
            @endforeach
        </div>
        <p class="mt-3 text-xs leading-6 text-stone-500">مدرک غیرفعال از فرم‌ها حذف می‌شود ولی فایل‌های بارگذاری‌شده باقی می‌مانند. اگر «تأیید فقط با مدارک پذیرفته‌شده» در تنظیمات روشن باشد، همه مدارک الزامی باید پیش از تأیید پذیرفته شوند.</p>

    @else
        <x-ui.card padding="p-0">
            @forelse ($cases as $case)
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-stone-100 px-5 py-3 last:border-0" wire:key="ca-{{ $case->id }}">
                    <div>
                        <p class="font-semibold text-stone-900">#{{ fa_num($case->id) }} · {{ $case->member->fullName() }} → {{ $case->center->name }}</p>
                        <p class="text-xs text-stone-500">{{ $case->topic->label() }} · مشاور: {{ $case->counselor?->displayName() ?? '—' }} · رضایت: {{ $case->activeConsent ? 'فعال' : 'ندارد' }} · {{ fa_date($case->created_at) }}</p>
                    </div>
                    <x-ui.badge :tone="$case->status->tone()">{{ $case->status->label() }}</x-ui.badge>
                </div>
            @empty
                <div class="p-5"><x-ui.empty icon="document" title="پرونده‌ای ثبت نشده است"/></div>
            @endforelse
        </x-ui.card>
        @if ($cases->hasPages())<div class="mt-4">{{ $cases->links() }}</div>@endif
    @endif

    <x-ui.modal model="showCreate" title="ثبت مرکز مشاوره">
        <form id="create-center-form" wire:submit="createCenter" class="space-y-3" novalidate>
            <x-ui.input name="newCenterName" label="نام رسمی مرکز"/>
            <p class="text-xs leading-6 text-stone-500">پس از ثبت، فرم کامل مرکز (اطلاعات، مدارک و نماینده) باز می‌شود. مرکز تا تأیید شما برای اعضا نمایش داده نمی‌شود.</p>
        </form>
        <x-slot:footer>
            <x-ui.button variant="secondary" size="sm" x-on:click="open = false">انصراف</x-ui.button>
            <x-ui.button type="submit" form="create-center-form" size="sm" target="createCenter">ثبت و ادامه</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>

    <x-ui.modal model="showType" :title="$typeId ? 'ویرایش نوع مدرک' : 'نوع مدرک تازه'">
        @if ($type !== [])
            <form id="type-form" wire:submit="saveType" class="space-y-4" novalidate>
                <x-ui.select name="type.applies_to" label="برای" :options="['center' => 'مرکز', 'counselor' => 'مشاور']" :placeholder="null"/>
                <x-ui.input name="type.title" label="عنوان مدرک"/>
                <x-ui.textarea name="type.description" label="راهنما برای بارگذاری‌کننده (اختیاری)" rows="2"/>
                <x-ui.input name="type.sort_order" label="ترتیب نمایش" ltr inputmode="numeric"/>
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model="type.is_required" class="size-4 rounded border-stone-300 text-brand-700">الزامی</label>
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model="type.is_active" class="size-4 rounded border-stone-300 text-brand-700">فعال</label>
            </form>
        @endif
        <x-slot:footer>
            <x-ui.button variant="secondary" size="sm" x-on:click="open = false">انصراف</x-ui.button>
            <x-ui.button type="submit" form="type-form" size="sm" target="saveType">ذخیره</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>

    <x-ui.modal model="showCancel" title="لغو نوبت توسط پشتیبانی">
        <form id="cancel-form" wire:submit="cancelAppointment" novalidate>
            <x-ui.textarea name="cancelReason" label="دلیل (به عضو و مرکز نمایش داده می‌شود)" rows="3" maxlength="500"/>
        </form>
        <x-slot:footer>
            <x-ui.button variant="secondary" size="sm" x-on:click="open = false">انصراف</x-ui.button>
            <x-ui.button type="submit" form="cancel-form" size="sm" variant="danger" target="cancelAppointment">لغو نوبت</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>

    <x-ui.modal model="showRefer" title="ارجاع عضو به مرکز مشاوره">
        @if ($refer !== [])
            <form id="refer-form" wire:submit="saveReferral" class="space-y-4" novalidate>
                <x-ui.input name="refer.member" label="شناسه یا شماره موبایل عضو" ltr/>
                <x-ui.select name="refer.center_id" label="مرکز (فقط مراکز تأییدشده)" :options="$centerOptions" :placeholder="null"/>
                <x-ui.select name="refer.topic" label="موضوع" :options="collect($topics)->mapWithKeys(fn ($t) => [$t->value => $t->label()])->all()" :placeholder="null"/>
                <x-ui.textarea name="refer.note" label="توضیح برای عضو (اختیاری)" rows="2"/>
                <p class="text-xs leading-6 text-stone-500">تا عضو رضایت ندهد، هیچ اطلاعاتی با مرکز به اشتراک گذاشته نمی‌شود.</p>
            </form>
        @endif
        <x-slot:footer>
            <x-ui.button variant="secondary" size="sm" x-on:click="open = false">انصراف</x-ui.button>
            <x-ui.button type="submit" form="refer-form" size="sm" target="saveReferral">ثبت ارجاع</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>
</div>
