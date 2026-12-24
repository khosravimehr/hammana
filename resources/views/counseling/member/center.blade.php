<div>
    <p class="mb-4 text-sm"><a href="{{ route('counseling') }}" class="font-semibold text-brand-700 hover:underline">← همه مراکز</a></p>
    <x-ui.card class="mb-6">
        <div class="flex flex-wrap items-start gap-5">
            @if ($center->logo_path)
                <img src="{{ route('counseling.logo', $center) }}" alt="نشان {{ $center->name }}" class="size-20 rounded-2xl border border-stone-200 object-cover">
            @endif
            <div class="min-w-0 flex-1">
                <h1 class="text-2xl font-extrabold text-stone-900">{{ $center->name }}</h1>
                <p class="mt-1 text-stone-500">{{ $types[$center->center_type] ?? '' }}</p>
                <dl class="mt-3 grid gap-2 text-sm text-stone-600 sm:grid-cols-2">
                    @if ($center->city)<div class="flex gap-2"><x-ui.icon name="map-pin" class="size-5 shrink-0 text-stone-400"/><dd>{{ $center->city->province?->name }}، {{ $center->city->name }}، {{ $center->address }}</dd></div>@endif
                    @if ($center->phone)<div class="flex gap-2"><x-ui.icon name="phone" class="size-5 shrink-0 text-stone-400"/><dd dir="ltr">{{ fa_num($center->phone) }}</dd></div>@endif
                    @if ($center->website)<div class="flex gap-2"><x-ui.icon name="link" class="size-5 shrink-0 text-stone-400"/><dd><a href="{{ $center->website }}" target="_blank" rel="noopener nofollow" class="text-brand-700 hover:underline" dir="ltr">{{ parse_url($center->website, PHP_URL_HOST) }}</a></dd></div>@endif
                    <div class="flex gap-2"><x-ui.icon name="shield" class="size-5 shrink-0 text-stone-400"/><dd>پروانه فعالیت تأییدشده توسط هم‌مانا</dd></div>
                </dl>
            </div>
        </div>
        @if ($center->description)<p class="mt-5 leading-8 text-stone-700">{{ $center->description }}</p>@endif
        @if ($center->specialties)
            <div class="mt-4 flex flex-wrap gap-1.5">@foreach (\App\Modules\Counseling\Support\CounselingCatalog::labels($center->specialties, $specialties) as $label)<x-ui.badge tone="brand">{{ $label }}</x-ui.badge>@endforeach</div>
        @endif
    </x-ui.card>

    <h2 class="mb-3 font-bold text-stone-800">مشاوران</h2>
    <div class="grid gap-5 md:grid-cols-2">
        @forelse ($counselors as $c)
            <x-ui.card wire:key="mc-{{ $c->id }}">
                <div class="flex items-start gap-4">
                    @if ($c->photo_path)
                        <img src="{{ route('counseling.photo', $c) }}" alt="" class="size-16 shrink-0 rounded-full border border-stone-200 object-cover">
                    @else
                        <span class="grid size-16 shrink-0 place-items-center rounded-full bg-stone-100 text-stone-400"><x-ui.icon name="user" class="size-8"/></span>
                    @endif
                    <div class="min-w-0">
                        <h3 class="font-bold text-stone-900">{{ $c->displayName() }}</h3>
                        <p class="text-sm text-stone-600">{{ $c->specialty }}</p>
                        <p class="text-xs text-stone-500">{{ $degrees[$c->degree] ?? '' }} {{ $c->field_of_study }} · {{ fa_num($c->experience_years ?? 0) }} سال تجربه</p>
                        <div class="mt-2 flex flex-wrap gap-1.5">@foreach ($c->enabledMethods() as $m)<x-ui.badge tone="success"><x-ui.icon :name="$m->icon()" class="size-3.5"/>{{ $m->label() }}</x-ui.badge>@endforeach</div>
                    </div>
                </div>
                <x-ui.button size="sm" class="mt-4" :href="route('counseling.counselor', $c)">معرفی و رزرو نوبت</x-ui.button>
            </x-ui.card>
        @empty
            <x-ui.card class="md:col-span-2"><x-ui.empty icon="users" title="فعلاً مشاوری با نوبت آزاد در این مرکز نیست"/></x-ui.card>
        @endforelse
    </div>
</div>
