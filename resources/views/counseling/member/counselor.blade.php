<div>
    <p class="mb-4 text-sm"><a href="{{ route('counseling.center', $c->counseling_center_id) }}" class="font-semibold text-brand-700 hover:underline">← {{ $c->center->name }}</a></p>
    <div class="grid grid-cols-1 gap-6 lg:grid-cols-[minmax(0,1fr)_24rem]">
        <div class="min-w-0 space-y-6">
            <x-ui.card>
                <div class="flex flex-wrap items-start gap-5">
                    @if ($c->photo_path)
                        <img src="{{ route('counseling.photo', $c) }}" alt="عکس {{ $c->displayName() }}" class="size-24 rounded-full border border-stone-200 object-cover">
                    @endif
                    <div class="min-w-0">
                        <h1 class="text-2xl font-extrabold text-stone-900">{{ $c->displayName() }}</h1>
                        <p class="mt-1 text-stone-600">{{ $c->specialty }}</p>
                        <p class="mt-1 text-sm text-stone-500">{{ $degrees[$c->degree] ?? '' }} {{ $c->field_of_study }} · {{ fa_num($c->experience_years ?? 0) }} سال تجربه · پروانه تأییدشده</p>
                    </div>
                </div>
                @if ($c->bio)<p class="mt-5 leading-8 text-stone-700">{{ $c->bio }}</p>@endif
                <dl class="mt-5 space-y-3 text-sm">
                    @if ($c->expertise)
                        <div><dt class="font-semibold text-stone-700">حوزه‌های کاری</dt><dd class="mt-1 flex flex-wrap gap-1.5">@foreach (\App\Modules\Counseling\Support\CounselingCatalog::labels($c->expertise, $specialties) as $l)<x-ui.badge tone="brand">{{ $l }}</x-ui.badge>@endforeach</dd></div>
                    @endif
                    @if ($c->qualifications)<div><dt class="font-semibold text-stone-700">سوابق</dt><dd class="mt-1 leading-7 text-stone-600">{{ $c->qualifications }}</dd></div>@endif
                    @if ($c->languages)<div><dt class="font-semibold text-stone-700">زبان‌ها</dt><dd class="mt-1 text-stone-600">{{ implode('، ', \App\Modules\Counseling\Support\CounselingCatalog::labels($c->languages, $languages)) }}</dd></div>@endif
                </dl>
            </x-ui.card>
        </div>

        <x-ui.card title="رزرو نوبت" class="min-w-0 lg:sticky lg:top-24 lg:self-start">
            @if ($error)<x-ui.alert tone="danger" class="mb-4">{{ $error }}</x-ui.alert>@endif
            <form wire:submit="book" class="space-y-5" novalidate>
                <fieldset class="min-w-0">
                    <legend class="mb-2 text-sm font-semibold text-stone-700">روش مشاوره</legend>
                    <div class="grid grid-cols-2 gap-2">
                        @foreach ($c->enabledMethods() as $m)
                            <label class="flex cursor-pointer items-center justify-center gap-2 rounded-xl border border-stone-200 px-3 py-2.5 text-sm font-semibold has-[:checked]:border-brand-600 has-[:checked]:bg-brand-50 has-[:checked]:text-brand-800">
                                <input type="radio" wire:model.live="method" value="{{ $m->value }}" class="sr-only"><x-ui.icon :name="$m->icon()" class="size-5"/>{{ $m->label() }}
                            </label>
                        @endforeach
                    </div>
                </fieldset>
                <div class="rounded-xl bg-stone-50 p-3 text-sm leading-7 text-stone-600">
                    <p>مدت جلسه: {{ fa_num($config->session_minutes) }} دقیقه @if ($config->fee_rial) · هزینه: {{ fa_money($config->fee_rial) }} (پرداخت در مرکز)@endif</p>
                    @if ($methodEnum->value === 'in_person')
                        <p class="flex gap-1.5"><x-ui.icon name="map-pin" class="mt-1 size-4 shrink-0"/>محل جلسه: {{ $config->locationText() }}</p>
                    @else
                        <p>پیوند جلسه پس از تأیید نوبت برای شما نمایش داده می‌شود.</p>
                    @endif
                </div>

                @if ($days === [])
                    <x-ui.empty icon="clock" title="فعلاً نوبت آزادی نیست" text="روش دیگر یا چند روز بعد را بررسی کنید."/>
                @else
                    <fieldset class="min-w-0">
                        <legend class="mb-2 text-sm font-semibold text-stone-700">روز</legend>
                        <div class="-mx-1 flex gap-2 overflow-x-auto px-1 pb-2">
                            @foreach ($days as $date => $daySlots)
                                <button type="button" wire:click="pickDay('{{ $date }}')" wire:key="day-{{ $date }}" @if ($day === $date) aria-pressed="true" @endif
                                    class="shrink-0 rounded-xl border px-3 py-2 text-center text-sm {{ $day === $date ? 'border-brand-600 bg-brand-700 text-white' : 'border-stone-200 text-stone-700 hover:bg-stone-50' }}">
                                    <span class="block font-semibold">{{ fa_date(\Carbon\CarbonImmutable::parse($date), 'l') }}</span>
                                    <span class="block text-xs">{{ fa_date(\Carbon\CarbonImmutable::parse($date), 'j F') }}</span>
                                </button>
                            @endforeach
                        </div>
                    </fieldset>
                    <fieldset class="min-w-0">
                        <legend class="mb-2 text-sm font-semibold text-stone-700">ساعت</legend>
                        <div class="grid grid-cols-3 gap-2 sm:grid-cols-4">
                            @foreach ($slots as $s)
                                @php $value = $s->toDateTimeString(); @endphp
                                <button type="button" wire:click="pickSlot('{{ $value }}')" wire:key="slot-{{ $s->getTimestamp() }}" @if ($slot === $value) aria-pressed="true" @endif
                                    class="rounded-lg border px-2 py-2 text-sm font-semibold {{ $slot === $value ? 'border-brand-600 bg-brand-700 text-white' : 'border-stone-200 text-stone-700 hover:bg-stone-50' }}" dir="ltr">{{ fa_num($s->format('H:i')) }}</button>
                            @endforeach
                        </div>
                        @error('slot')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                    </fieldset>

                    <x-ui.select name="topic" label="موضوع مشاوره" :options="$topics" :placeholder="null"/>
                    <x-ui.textarea name="note" label="توضیح برای مرکز (اختیاری)" rows="2" maxlength="1000"/>
                    <fieldset class="rounded-xl border border-stone-200 p-3">
                        <legend class="px-1 text-sm font-semibold text-stone-700">اشتراک اطلاعات با مرکز (اختیاری)</legend>
                        @foreach ($scopes as $key => $label)
                            <label class="mt-1 flex items-start gap-2 text-sm"><input type="checkbox" wire:model="share" value="{{ $key }}" class="mt-1 size-4 rounded border-stone-300 text-brand-700">{{ $label }}</label>
                        @endforeach
                        <p class="mt-2 text-xs leading-6 text-stone-500">اشتراک اطلاعات پروفایل اختیاری است و هر زمان می‌توانید آن را لغو کنید. کد ملی شما نمایش داده نمی‌شود.</p>
                    </fieldset>
                    <x-ui.alert tone="info">
                        با ثبت درخواست، نام و جزئیات نوبت شما برای مرکز نمایش داده می‌شود. مدیر مرکز برای هماهنگی نوبت، شماره تماس شما <bdi dir="ltr">{{ auth()->user()->mobile }}</bdi> را از زمان ثبت درخواست تا پایان جلسه می‌بیند. در «نوبت‌های من» می‌توانید نمایش شماره را متوقف کنید.
                    </x-ui.alert>
                    <x-ui.button type="submit" block target="book" :disabled="$slot === ''">
                        {{ $slot !== '' ? 'درخواست نوبت '.fa_date(\Carbon\CarbonImmutable::parse($slot), 'l j F').' ساعت '.fa_num(\Carbon\CarbonImmutable::parse($slot)->format('H:i')) : 'یک زمان انتخاب کنید' }}
                    </x-ui.button>
                @endif
            </form>
        </x-ui.card>
    </div>
</div>
