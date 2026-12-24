{{--
  What other members see. Never shows the last name, national ID, birth date,
  mobile or attributes marked private. Inputs: $profile (with user, city), $photo (?ProfilePhoto),
  $attributeRows (list of [label, display]).
--}}
@php $user = $profile->user; @endphp
<article class="card overflow-hidden">
    <div class="relative aspect-[4/3] bg-gradient-to-br from-brand-700 to-brand-900">
        @if ($photo)
            <img src="{{ $photo->url('thumb') }}" alt="عکس {{ $user->first_name }}" class="size-full object-cover" loading="lazy">
        @else
            <div class="grid size-full place-items-center">
                <span class="grid size-20 place-items-center rounded-full border-4 border-gold-400/40 text-3xl font-extrabold text-white">{{ mb_substr($user->first_name, 0, 1) }}</span>
            </div>
        @endif
    </div>
    <div class="space-y-3 p-5">
        <div class="flex items-baseline justify-between gap-2">
            <h3 class="text-lg font-extrabold text-stone-900">{{ $user->first_name }}</h3>
            @if ($profile->age())<span class="text-sm text-stone-500">{{ fa_num($profile->age()) }} ساله</span>@endif
        </div>
        <ul class="space-y-1.5 text-sm text-stone-600">
            @if ($profile->city)<li class="flex items-center gap-2"><x-ui.icon name="map-pin" class="size-4 text-brand-600"/>{{ $profile->city->name }}</li>@endif
            @if ($profile->education)<li class="flex items-center gap-2"><x-ui.icon name="academic-cap" class="size-4 text-brand-600"/>{{ $profile->education->label() }}</li>@endif
            @if ($profile->occupation)<li class="flex items-center gap-2"><x-ui.icon name="briefcase" class="size-4 text-brand-600"/>{{ $profile->occupation }}</li>@endif
        </ul>
        <div class="flex flex-wrap gap-1.5">
            @if ($profile->marital_status)<x-ui.badge>{{ $profile->marital_status->label() }}</x-ui.badge>@endif
            @if ($profile->height_cm)<x-ui.badge>قد {{ fa_num($profile->height_cm) }}</x-ui.badge>@endif
        </div>
        @if ($profile->bio)
            <p class="line-clamp-4 border-t border-stone-100 pt-3 text-sm leading-7 text-stone-700">{{ $profile->bio }}</p>
        @endif
        @if (! empty($attributeRows))
            <dl class="space-y-1 border-t border-stone-100 pt-3 text-sm">
                @foreach ($attributeRows as [$label, $value])
                    <div class="flex justify-between gap-3"><dt class="text-stone-500">{{ $label }}</dt><dd class="text-left font-semibold text-stone-800">{{ $value }}</dd></div>
                @endforeach
            </dl>
        @endif
    </div>
</article>
