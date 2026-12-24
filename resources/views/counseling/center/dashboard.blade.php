<div>
    <x-ui.page-header :title="$center->name" :description="'پنل مرکز مشاوره · '.$role->label()">
        <x-ui.badge :tone="$center->status->tone()">{{ $center->status->label() }}</x-ui.badge>
    </x-ui.page-header>
    <x-ui.flash class="mb-6"/>

    @if ($center->status->value !== 'approved')
        <x-ui.card class="mb-6" title="وضعیت درخواست عضویت">
            @switch($center->status->value)
                @case('draft')
                    <p class="leading-7 text-stone-600">درخواست شما هنوز ارسال نشده است. اطلاعات و مدارک مرکز را کامل و برای بررسی ارسال کنید.</p>
                    @break
                @case('submitted')
                @case('under_review')
                    <p class="leading-7 text-stone-600">درخواست شما در {{ fa_date($center->submitted_at, 'j F Y') }} ارسال شد و {{ $center->status->value === 'under_review' ? 'در حال بررسی کارشناسان هم‌مانا است' : 'در صف بررسی است' }}. نتیجه با پیامک و اعلان اطلاع داده می‌شود.</p>
                    @break
                @default
                    @if ($center->review_message)
                        <x-ui.alert :tone="$center->status->value === 'needs_info' ? 'warning' : 'danger'" title="پیام کارشناس هم‌مانا">{{ branded_text($center->review_message) }}</x-ui.alert>
                    @endif
            @endswitch
            @if ($missing !== [])
                <div class="mt-4">
                    <p class="text-sm font-semibold text-stone-700">موارد ناقص:</p>
                    <ul class="mt-1 list-disc space-y-0.5 ps-5 text-sm text-stone-600">@foreach (array_slice($missing, 0, 8) as $item)<li>{{ $item }}</li>@endforeach</ul>
                </div>
            @endif
            @if ($role->managesCenter())
                <x-ui.button :href="route('center.application')" class="mt-4" icon="pencil">{{ $center->status->isEditable() ? 'تکمیل و ارسال درخواست' : 'مشاهده درخواست' }}</x-ui.button>
                @if ($center->status->value !== 'suspended')
                    <x-ui.button :href="route('center.counselors')" variant="secondary" class="mt-4" icon="users">آماده‌سازی پرونده مشاوران</x-ui.button>
                @endif
            @endif
        </x-ui.card>
    @endif

    @if ($center->status->value === 'approved' || $center->status->value === 'suspended')
        <div class="mb-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <x-ui.stat label="مشاوران فعال و تأییدشده" :value="fa_num($counselorCounts['approved'])"/>
            <x-ui.stat label="مشاوران در حال بررسی" :value="fa_num($counselorCounts['pending'])"/>
            <x-ui.stat label="مشاوران نیازمند اقدام" :value="fa_num($counselorCounts['attention'])"/>
            <x-ui.stat label="درخواست‌های نوبت در انتظار" :value="fa_num($pendingRequests)"/>
        </div>
    @endif

    <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_20rem]">
        <x-ui.card title="جلسه‌های پیش رو" padding="p-0">
            @forelse ($upcoming as $a)
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-stone-100 px-5 py-3 last:border-0" wire:key="up-{{ $a->id }}">
                    <div>
                        <p class="font-semibold text-stone-900">{{ $a->when() }}</p>
                        <p class="text-sm text-stone-500">{{ $a->counselor->displayName() }} · {{ $a->method->label() }}</p>
                    </div>
                </div>
            @empty
                <div class="p-5"><x-ui.empty icon="clock" title="جلسه تأییدشده‌ای پیش رو نیست"/></div>
            @endforelse
            <div class="border-t border-stone-100 px-5 py-3"><a href="{{ route('center.appointments') }}" class="text-sm font-semibold text-brand-700 hover:underline">همه نوبت‌ها و تقویم</a></div>
        </x-ui.card>

        <x-ui.card title="پیام‌ها و اعلان‌ها">
            <ul class="space-y-3 text-sm">
                @forelse ($messages as $n)
                    <li class="leading-7 {{ $n->read_at ? 'text-stone-500' : 'font-semibold text-stone-800' }}">{{ $n->data['message'] ?? '' }}<span class="block text-xs font-normal text-stone-400">{{ fa_date($n->created_at, 'j F، H:i') }}</span></li>
                @empty
                    <li class="text-stone-500">پیامی ندارید.</li>
                @endforelse
            </ul>
            <a href="{{ route('notifications') }}" class="mt-3 inline-block text-sm font-semibold text-brand-700 hover:underline">همه اعلان‌ها</a>
        </x-ui.card>
    </div>
</div>
