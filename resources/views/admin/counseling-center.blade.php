<div>
    <p class="mb-3 text-sm"><a href="{{ route('admin.counseling') }}" class="font-semibold text-brand-700 hover:underline">← مراکز مشاوره</a></p>
    <x-ui.page-header :title="$center->name" :description="($types[$center->center_type] ?? 'نوع مرکز ثبت نشده').' · '.($center->city ? $center->city->province?->name.'، '.$center->city->name : 'شهر ثبت نشده').' · '.($center->source === 'admin' ? 'ثبت توسط مدیر' : 'ثبت‌نام خود مرکز')">
        <x-ui.badge :tone="$center->status->tone()">{{ $center->status->label() }}</x-ui.badge>
        @if ($canManage)
            <x-ui.button size="sm" variant="secondary" icon="pencil" :href="route('admin.counseling.center.edit', $center)">ویرایش اطلاعات و مدارک</x-ui.button>
        @endif
    </x-ui.page-header>

    @if ($notice)<x-ui.alert tone="success" class="mb-4">{{ $notice }}</x-ui.alert>@endif
    @if ($center->licenseExpired())<x-ui.alert tone="danger" class="mb-4">اعتبار پروانه این مرکز تمام شده است{{ setting('counseling.block_expired_license') ? ' و رزرو تازه برای آن بسته است' : '' }}.</x-ui.alert>@endif

    <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_22rem]">
        <div class="min-w-0 space-y-6">
            <x-ui.card title="اطلاعات مرکز">
                <dl class="grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
                    @foreach ([
                        'شماره پروانه' => $center->license_no, 'مرجع صدور' => $center->license_issuer,
                        'پایان اعتبار پروانه' => $center->license_expires_on ? fa_date($center->license_expires_on) : null,
                        'تلفن' => $center->phone, 'ایمیل' => $center->email, 'وب‌سایت' => $center->website,
                        'کد پستی' => $center->postal_code, 'نشانی' => $center->address,
                        'نماینده' => $center->representative_name ? $center->representative_name.' ('.$center->representative_position.')' : null,
                        'موبایل نماینده' => $center->representative_mobile,
                    ] as $label => $value)
                        <div class="min-w-0">
                            <dt class="text-xs text-stone-500">{{ $label }}</dt>
                            <dd class="mt-0.5 break-words font-semibold text-stone-800" @if (in_array($label, ['تلفن', 'ایمیل', 'وب‌سایت', 'موبایل نماینده', 'کد پستی', 'شماره پروانه'], true)) dir="ltr" class="text-right" @endif>{{ filled($value) ? $value : '—' }}</dd>
                        </div>
                    @endforeach
                </dl>
                @if ($center->specialties)
                    <div class="mt-4 flex flex-wrap gap-1.5">
                        @foreach ($center->specialties as $s)<x-ui.badge tone="brand">{{ $specialties[$s] ?? $s }}</x-ui.badge>@endforeach
                    </div>
                @endif
                @if ($center->description)<p class="mt-4 whitespace-pre-line text-sm leading-7 text-stone-700">{{ $center->description }}</p>@endif
                @if ($center->logo_path)<img src="{{ route('counseling.logo', $center) }}" alt="نشان مرکز" class="mt-4 size-20 rounded-xl object-cover ring-1 ring-stone-200">@endif
                @if ($missing !== [])
                    <x-ui.alert tone="warning" class="mt-4" title="موارد ناقص">{{ implode('، ', $missing) }}</x-ui.alert>
                @endif
            </x-ui.card>

            <x-ui.card title="مدارک">
                @include('counseling.partials.documents', ['rows' => $documentRows, 'editable' => false, 'reviewable' => auth()->user()->can('counseling.review') && (array_key_exists('approve', $decisions) || $center->status->value === 'approved')])
            </x-ui.card>

            <x-ui.card title="مشاوران مرکز">
                <ul class="divide-y divide-stone-100">
                    @forelse ($counselors as $c)
                        <li class="flex flex-wrap items-center justify-between gap-2 py-2.5" wire:key="co-{{ $c->id }}">
                            <a href="{{ route('admin.counseling.counselor', $c) }}" class="font-semibold text-brand-700 hover:underline">{{ $c->displayName() }}</a>
                            <x-ui.badge :tone="$c->status->tone()">{{ $c->status->label() }}</x-ui.badge>
                        </li>
                    @empty
                        <li class="py-2 text-sm text-stone-500">هنوز مشاوری ثبت نشده است.</li>
                    @endforelse
                </ul>
                @if ($canManage && in_array($center->status->value, ['approved', 'suspended'], true))
                    <x-ui.button class="mt-3" size="sm" variant="secondary" icon="plus" :href="route('admin.counseling.center.counselor.create', $center)">ثبت مشاور برای این مرکز</x-ui.button>
                @endif
            </x-ui.card>
        </div>

        <div class="space-y-6">
            <x-ui.card title="تصمیم">
                @if ($center->review_message)
                    <p class="mb-3 rounded-lg bg-stone-50 px-3 py-2 text-sm leading-7 text-stone-700">آخرین پیام به مرکز: {{ $center->review_message }}</p>
                @endif
                <p class="mb-3 text-sm text-stone-600">مدارک الزامی پذیرفته‌شده: {{ $completeness['done'] ? 'کامل' : 'ناقص ('.implode('، ', $completeness['missing']).')' }}</p>
                <div class="flex flex-col gap-2">
                    @forelse ($decisions as $action => $label)
                        <x-ui.button size="sm" :variant="in_array($action, ['reject', 'suspend'], true) ? 'danger' : ($action === 'approve' || $action === 'reactivate' ? 'primary' : 'secondary')" wire:click="ask('{{ $action }}')">{{ $label }}</x-ui.button>
                    @empty
                        <p class="text-sm text-stone-500">{{ auth()->user()->can('counseling.review') ? 'در وضعیت فعلی تصمیمی لازم نیست.' : 'تصمیم‌گیری نیاز به دسترسی «تأیید، رد و تعلیق» دارد.' }}</p>
                    @endforelse
                </div>
                @if ($center->approved_at)<p class="mt-3 text-xs text-stone-500">تأیید: {{ fa_date($center->approved_at) }}{{ $center->approver ? ' · '.$center->approver->fullName() : '' }}</p>@endif
            </x-ui.card>

            <x-ui.card title="کاربران مرکز">
                <ul class="divide-y divide-stone-100">
                    @forelse ($members as $m)
                        <li class="flex items-center justify-between gap-2 py-2.5 text-sm" wire:key="cu-{{ $m->id }}">
                            <div>
                                <p class="font-semibold text-stone-800">{{ $m->user->fullName() }}</p>
                                <p class="text-xs text-stone-500"><span dir="ltr">{{ mask_mobile($m->user->mobile) }}</span> · {{ $m->role->label() }}</p>
                            </div>
                            @if ($canManage)
                                <button type="button" wire:click="removeUser({{ $m->id }})" wire:confirm="دسترسی این کاربر به مرکز برداشته شود؟" class="font-semibold text-red-700 hover:underline">حذف</button>
                            @endif
                        </li>
                    @empty
                        <li class="py-2 text-sm text-stone-500">هیچ کاربری به مرکز متصل نیست.</li>
                    @endforelse
                </ul>
                @if ($canManage)
                    <form wire:submit="addUser" class="mt-4 space-y-3 border-t border-stone-100 pt-4" novalidate>
                        <div class="grid grid-cols-2 gap-3">
                            <x-ui.input name="user.first_name" label="نام"/>
                            <x-ui.input name="user.last_name" label="نام خانوادگی"/>
                        </div>
                        <x-ui.input name="user.mobile" label="موبایل" ltr inputmode="tel"/>
                        <x-ui.select name="user.role" label="نقش" :options="$roles" :placeholder="null"/>
                        <x-ui.button type="submit" size="sm" block target="addUser">افزودن کاربر</x-ui.button>
                    </form>
                @endif
            </x-ui.card>

            <x-ui.card title="تاریخچه">
                @include('counseling.partials.history', ['events' => $events, 'internal' => true])
            </x-ui.card>
        </div>
    </div>

    @include('admin.partials.counseling-decision-modals', ['subject' => 'center'])
</div>
