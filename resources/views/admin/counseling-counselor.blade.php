<div>
    <p class="mb-3 text-sm">
        <a href="{{ route('admin.counseling', ['tab' => 'counselors']) }}" class="font-semibold text-brand-700 hover:underline">← مشاوران</a>
        <span class="text-stone-400">·</span>
        <a href="{{ route('admin.counseling.center', $counselor->center) }}" class="font-semibold text-brand-700 hover:underline">مرکز {{ $counselor->center->name }}</a>
    </p>
    <x-ui.page-header :title="$counselor->displayName()" :description="$counselor->center->name.' ('.$counselor->center->status->label().')'.($counselor->is_active ? '' : ' · غیرفعال توسط مرکز')">
        <x-ui.badge :tone="$counselor->status->tone()">{{ $counselor->status->label() }}</x-ui.badge>
        @if ($canManage)
            <x-ui.button size="sm" variant="secondary" icon="pencil" :href="route('admin.counseling.counselor.edit', $counselor)">ویرایش</x-ui.button>
            <x-ui.button size="sm" variant="secondary" icon="clock" :href="route('admin.counseling.counselor.schedule', $counselor)">روش‌ها و ساعات کاری</x-ui.button>
        @endif
    </x-ui.page-header>

    @if ($notice)<x-ui.alert tone="success" class="mb-4">{{ $notice }}</x-ui.alert>@endif
    @if ($counselor->center->status->value !== 'approved')<x-ui.alert tone="warning" class="mb-4">مرکز این مشاور در وضعیت «{{ $counselor->center->status->label() }}» است؛ تا تأیید مرکز، رزرو برای مشاور ممکن نیست.</x-ui.alert>@endif
    @if ($counselor->licenseExpired())<x-ui.alert tone="danger" class="mb-4">اعتبار پروانه این مشاور تمام شده است.</x-ui.alert>@endif

    <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_22rem]">
        <div class="min-w-0 space-y-6">
            <x-ui.card title="اطلاعات حرفه‌ای">
                <div class="flex flex-wrap gap-4">
                    @if ($counselor->photo_path)<img src="{{ route('counseling.photo', $counselor) }}" alt="عکس مشاور" class="size-20 rounded-xl object-cover ring-1 ring-stone-200">@endif
                    <dl class="grid min-w-0 flex-1 gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
                        @foreach ([
                            'مدرک' => ($degrees[$counselor->degree] ?? $counselor->degree).($counselor->field_of_study ? ' · '.$counselor->field_of_study : ''),
                            'شماره پروانه / نظام' => $counselor->license_no, 'مرجع صدور' => $counselor->license_issuer,
                            'پایان اعتبار پروانه' => $counselor->license_expires_on ? fa_date($counselor->license_expires_on) : null,
                            'سابقه' => $counselor->experience_years !== null ? fa_num($counselor->experience_years).' سال' : null,
                            'زبان‌ها' => implode('، ', \App\Modules\Counseling\Support\CounselingCatalog::labels($counselor->languages, $languages)),
                            'موبایل' => $counselor->mobile ? mask_mobile($counselor->mobile) : null,
                            'حساب ورود' => $counselor->user_id ? 'دارد' : 'پس از تأیید ساخته می‌شود',
                        ] as $label => $value)
                            <div class="min-w-0">
                                <dt class="text-xs text-stone-500">{{ $label }}</dt>
                                <dd class="mt-0.5 break-words font-semibold text-stone-800">{{ filled($value) ? $value : '—' }}</dd>
                            </div>
                        @endforeach
                    </dl>
                </div>
                @if ($counselor->expertise)
                    <div class="mt-4 flex flex-wrap gap-1.5">
                        @foreach (\App\Modules\Counseling\Support\CounselingCatalog::labels($counselor->expertise, $specialties) as $label)<x-ui.badge tone="brand">{{ $label }}</x-ui.badge>@endforeach
                    </div>
                @endif
                @if ($counselor->bio)<p class="mt-4 whitespace-pre-line text-sm leading-7 text-stone-700">{{ $counselor->bio }}</p>@endif
                @if ($counselor->qualifications)<p class="mt-3 whitespace-pre-line text-sm leading-7 text-stone-600">{{ $counselor->qualifications }}</p>@endif
                @if ($missing !== [])<x-ui.alert tone="warning" class="mt-4" title="موارد ناقص">{{ implode('، ', $missing) }}</x-ui.alert>@endif
            </x-ui.card>

            <x-ui.card title="مدارک">
                @include('counseling.partials.documents', ['rows' => $documentRows, 'editable' => false, 'reviewable' => auth()->user()->can('counseling.review') && ($decisions !== [] || $counselor->status->value === 'approved')])
            </x-ui.card>

            <x-ui.card title="روش‌های مشاوره و برنامه">
                <ul class="space-y-2 text-sm">
                    @foreach ($counselor->methods as $m)
                        <li wire:key="m-{{ $m->id }}"><span class="font-semibold">{{ $m->method->label() }}:</span>
                            {{ $m->is_enabled ? 'فعال · '.fa_num($m->session_minutes).' دقیقه'.($m->fee_rial !== null ? ' · '.fa_money(intdiv($m->fee_rial, 10)).' تومان' : '') : 'غیرفعال' }}</li>
                    @endforeach
                </ul>
                <ul class="mt-3 flex flex-wrap gap-1.5 text-xs">
                    @forelse ($counselor->availabilities->sortBy(['weekday', 'starts_at']) as $a)
                        <li class="rounded-lg bg-stone-100 px-2 py-1" wire:key="av-{{ $a->id }}">{{ $weekdays[$a->weekday] }} {{ fa_num(substr($a->starts_at, 0, 5)) }}–{{ fa_num(substr($a->ends_at, 0, 5)) }}</li>
                    @empty
                        <li class="text-stone-500">ساعات کاری تعریف نشده است.</li>
                    @endforelse
                </ul>
                <p class="mt-3 text-sm text-stone-600">نوبت‌های پیش رو: {{ fa_num($upcoming) }} · قابل رزرو برای اعضا: {{ $counselor->isBookable() ? 'بله' : 'خیر' }}</p>
            </x-ui.card>
        </div>

        <div class="space-y-6">
            <x-ui.card title="تصمیم">
                @if ($counselor->review_message)
                    <p class="mb-3 rounded-lg bg-stone-50 px-3 py-2 text-sm leading-7 text-stone-700">آخرین پیام به مرکز: {{ $counselor->review_message }}</p>
                @endif
                <p class="mb-3 text-sm text-stone-600">مدارک الزامی پذیرفته‌شده: {{ $completeness['done'] ? 'کامل' : 'ناقص ('.implode('، ', $completeness['missing']).')' }}</p>
                <div class="flex flex-col gap-2">
                    @forelse ($decisions as $action => $label)
                        <x-ui.button size="sm" :variant="in_array($action, ['reject', 'suspend'], true) ? 'danger' : ($action === 'approve' || $action === 'reactivate' ? 'primary' : 'secondary')" wire:click="ask('{{ $action }}')">{{ $label }}</x-ui.button>
                    @empty
                        <p class="text-sm text-stone-500">{{ auth()->user()->can('counseling.review') ? 'در وضعیت فعلی تصمیمی لازم نیست.' : 'تصمیم‌گیری نیاز به دسترسی «تأیید، رد و تعلیق» دارد.' }}</p>
                    @endforelse
                </div>
                @if ($counselor->approved_at)<p class="mt-3 text-xs text-stone-500">تأیید: {{ fa_date($counselor->approved_at) }}{{ $counselor->approver ? ' · '.$counselor->approver->fullName() : '' }}</p>@endif
            </x-ui.card>

            <x-ui.card title="تاریخچه">
                @include('counseling.partials.history', ['events' => $events, 'internal' => true])
            </x-ui.card>
        </div>
    </div>

    @include('admin.partials.counseling-decision-modals', ['subject' => 'counselor'])
</div>
