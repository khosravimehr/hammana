<div>
    <x-ui.page-header title="مشاوره" description="مراکز مشاوره تأییدشده همکار هم‌مانا. مشاور و زمان مناسب را انتخاب کنید و نوبت بگیرید؛ اشتراک اطلاعات پروفایل با مرکز فقط با رضایت شماست.">
        <x-ui.button variant="secondary" :href="route('counseling.appointments')" icon="clock">نوبت‌ها و پرونده‌های من</x-ui.button>
    </x-ui.page-header>

    <x-ui.card class="mb-6">
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <x-ui.select name="province" label="استان" :options="$provinces" placeholder="همه استان‌ها" live/>
            <x-ui.select name="city" label="شهر" :options="$cities" placeholder="همه شهرها" :disabled="$province === ''" live wire:key="d-cities-{{ $province }}"/>
            <x-ui.select name="specialty" label="حوزه تخصصی" :options="$specialties" placeholder="همه حوزه‌ها" live/>
            <x-ui.select name="method" label="روش مشاوره" :options="$methods" placeholder="حضوری و آنلاین" live/>
        </div>
    </x-ui.card>

    <div class="grid gap-5 md:grid-cols-2" wire:loading.class="opacity-60">
        @forelse ($centers as $center)
            <x-ui.card wire:key="dc-{{ $center->id }}">
                <div class="flex items-start gap-4">
                    @if ($center->logo_path)
                        <img src="{{ route('counseling.logo', $center) }}" alt="" class="size-14 shrink-0 rounded-xl border border-stone-200 object-cover">
                    @else
                        <span class="grid size-14 shrink-0 place-items-center rounded-xl bg-brand-50 text-brand-700"><x-ui.icon name="chat" class="size-7"/></span>
                    @endif
                    <div class="min-w-0">
                        <h2 class="font-bold text-stone-900">{{ $center->name }}</h2>
                        <p class="text-sm text-stone-500">{{ $types[$center->center_type] ?? '' }}@if ($center->city) · {{ $center->city->province?->name }}، {{ $center->city->name }}@endif</p>
                        <p class="mt-1 text-sm text-brand-800">{{ fa_num($center->bookable_count) }} مشاور با نوبت آزاد</p>
                    </div>
                </div>
                @if ($center->description)<p class="mt-3 line-clamp-3 text-sm leading-7 text-stone-600">{{ $center->description }}</p>@endif
                @if ($center->specialties)
                    <div class="mt-3 flex flex-wrap gap-1.5">
                        @foreach (\App\Modules\Counseling\Support\CounselingCatalog::labels($center->specialties, $specialties) as $label)<x-ui.badge>{{ $label }}</x-ui.badge>@endforeach
                    </div>
                @endif
                <x-ui.button size="sm" class="mt-4" :href="route('counseling.center', $center)">مشاهده مرکز و مشاوران</x-ui.button>
            </x-ui.card>
        @empty
            <x-ui.card class="md:col-span-2"><x-ui.empty icon="search" title="مرکزی با این شرایط پیدا نشد" text="فیلترها را تغییر دهید."/></x-ui.card>
        @endforelse
    </div>
    @if ($centers->hasPages())<div class="mt-6">{{ $centers->links() }}</div>@endif
</div>
