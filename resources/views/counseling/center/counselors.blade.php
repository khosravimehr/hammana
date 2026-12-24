<div>
    <x-ui.page-header title="مشاوران مرکز" description="هر مشاور جداگانه بررسی و تأیید می‌شود و فقط پس از تأیید، فعال بودن و تعیین ساعات کاری برای رزرو اعضا نمایش داده می‌شود.">
        @if ($manages && $center->status->value !== 'suspended')
            <x-ui.button :href="route('center.counselors.create')" icon="plus">ثبت مشاور تازه</x-ui.button>
        @endif
    </x-ui.page-header>
    <x-ui.flash class="mb-6"/>

    @if ($center->status->value !== 'approved')
        <x-ui.alert tone="info" class="mb-6">{{ $center->status->value === 'suspended' ? 'ثبت مشاور تازه و رزرو نوبت در زمان تعلیق مرکز بسته است.' : 'می‌توانید اطلاعات و مدارک مشاوران را ذخیره کنید. ارسال برای بررسی پس از تأیید مرکز امکان‌پذیر است.' }}</x-ui.alert>
    @endif

    <div class="mb-4 max-w-xs"><x-ui.select name="status" label="وضعیت" :options="$statuses" placeholder="همه" live/></div>

    <x-ui.card padding="p-0">
        @forelse ($counselors as $c)
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-stone-100 px-5 py-4 last:border-0" wire:key="cl-{{ $c->id }}">
                <div class="min-w-0">
                    <p class="font-bold text-stone-900">{{ $c->displayName() }}</p>
                    <p class="text-sm text-stone-500">{{ $c->specialty ?: 'تخصص وارد نشده' }}@if ($c->enabledMethods() !== []) · {{ collect($c->enabledMethods())->map->label()->join('، ') }}@endif</p>
                    @if ($c->review_message && in_array($c->status->value, ['needs_info', 'rejected', 'suspended'], true))
                        <p class="mt-1 text-sm text-red-700">پیام کارشناس: {{ branded_text($c->review_message) }}</p>
                    @endif
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <x-ui.badge :tone="$c->status->tone()">{{ $c->status->label() }}</x-ui.badge>
                    @if ($c->status->value === 'approved')
                        <x-ui.badge :tone="$c->is_active ? 'success' : 'neutral'">{{ $c->is_active ? 'فعال' : 'غیرفعال' }}</x-ui.badge>
                    @endif
                    @if ($manages)
                        <x-ui.button size="sm" variant="secondary" :href="route('center.counselors.edit', $c->id)" icon="pencil">{{ $c->status->isEditable() ? 'تکمیل / ویرایش' : 'مشاهده' }}</x-ui.button>
                    @endif
                    <x-ui.button size="sm" variant="secondary" :href="route('center.counselors.schedule', $c->id)" icon="clock">روش‌ها و ساعات کاری</x-ui.button>
                    @if ($manages && $c->status->value === 'approved')
                        <x-ui.button size="sm" variant="ghost" wire:click="toggle({{ $c->id }})" wire:confirm="{{ $c->is_active ? 'مشاور غیرفعال شود؟ رزرو تازه برای او بسته می‌شود؛ نوبت‌های ثبت‌شده باقی می‌مانند.' : 'مشاور فعال شود؟' }}">{{ $c->is_active ? 'غیرفعال کردن' : 'فعال کردن' }}</x-ui.button>
                    @endif
                </div>
            </div>
        @empty
            <div class="p-5"><x-ui.empty icon="users" title="مشاوری ثبت نشده است"/></div>
        @endforelse
    </x-ui.card>
</div>
