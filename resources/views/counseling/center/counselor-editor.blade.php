<div>
    <x-ui.page-header :title="$counselor ? $counselor->displayName() : 'ثبت مشاور تازه'"
        :description="$status->value === 'approved' && ! $adminMode ? 'نام و اطلاعات پروانه تأییدشده قفل است. معرفی، حوزه‌ها، عکس و مدارک تازه را می‌توانید به‌روز کنید.' : 'هر مرحله جداگانه ذخیره می‌شود. پس از تکمیل، مشاور را برای بررسی ارسال کنید.'">
        @if ($counselor)<x-ui.badge :tone="$status->tone()">{{ $status->label() }}</x-ui.badge>@endif
    </x-ui.page-header>
    <p class="mb-4 text-sm"><a href="{{ $backUrl }}" class="font-semibold text-brand-700 hover:underline">← بازگشت</a></p>

    <x-ui.flash class="mb-4"/>
    @if ($notice)<x-ui.alert tone="success" class="mb-4">{{ $notice }}</x-ui.alert>@endif
    @if ($counselor?->review_message && in_array($status->value, ['needs_info', 'rejected', 'suspended'], true))
        <x-ui.alert :tone="$status->value === 'needs_info' ? 'warning' : 'danger'" title="پیام کارشناس هم‌مانا" class="mb-4">{{ branded_text($counselor->review_message) }}</x-ui.alert>
    @endif
    @if ($locked)
        <x-ui.alert tone="info" class="mb-4">{{ $status->value === 'suspended' ? 'این مشاور تعلیق شده و اطلاعاتش قابل تغییر نیست.' : 'این مشاور در حال بررسی است؛ تا اعلام نتیجه امکان ویرایش نیست.' }}</x-ui.alert>
    @endif

    <x-ui.card>
        <nav aria-label="مراحل ثبت مشاور" class="mb-6 overflow-x-auto">
            <ol class="flex min-w-max gap-2">
                @foreach ($steps as $i => $label)
                    @php $n = $i + 1; @endphp
                    <li>
                        <button type="button" wire:click="goTo({{ $n }})" @disabled(! $counselor && $n > 1) @if ($n === $step) aria-current="step" @endif
                            class="flex items-center gap-2 rounded-full px-3 py-1.5 text-sm font-semibold transition disabled:cursor-not-allowed disabled:opacity-50 {{ $n === $step ? 'bg-brand-700 text-white' : 'bg-stone-100 text-stone-600 hover:bg-stone-200' }}">
                            <span class="grid size-6 place-items-center rounded-full {{ $n === $step ? 'bg-white/20' : 'bg-white' }} text-xs">{{ fa_num($n) }}</span>{{ $label }}
                        </button>
                    </li>
                @endforeach
            </ol>
        </nav>

        @if ($step <= 2)
            <form wire:submit="save" novalidate>
                <fieldset @disabled($locked) class="space-y-5">
                    @if ($step === 1)
                        <fieldset @disabled($officialLocked) class="space-y-5">
                            <div class="grid gap-5 sm:grid-cols-3">
                                <x-ui.input name="form.title" label="عنوان (اختیاری)" placeholder="مثلاً دکتر"/>
                                <x-ui.input name="form.first_name" label="نام"/>
                                <x-ui.input name="form.last_name" label="نام خانوادگی"/>
                            </div>
                            <div class="grid gap-5 sm:grid-cols-2">
                                <x-ui.select name="form.degree" label="مدرک تحصیلی" :options="$degrees"/>
                                <x-ui.input name="form.field_of_study" label="رشته تحصیلی" placeholder="مثلاً روان‌شناسی بالینی"/>
                                <x-ui.input name="form.license_no" label="شماره پروانه / نظام" ltr/>
                                <x-ui.input name="form.license_issuer" label="مرجع صدور پروانه"/>
                                <x-ui.input name="expires" label="تاریخ پایان اعتبار پروانه (اختیاری)" ltr placeholder="۱۴۰۶/۰۶/۳۱"/>
                            </div>
                        </fieldset>
                        <div class="grid gap-5 sm:grid-cols-2">
                            <x-ui.input name="form.experience_years" label="سال‌های تجربه حرفه‌ای" type="number" ltr min="0" max="60"/>
                            <x-ui.input name="form.mobile" label="موبایل مشاور (اختیاری)" ltr inputmode="tel" hint="اگر وارد شود، پس از تأیید برای مشاور حساب کاربری ساخته می‌شود تا نوبت‌ها و پرونده‌های خود را ببیند. به اعضا نمایش داده نمی‌شود."/>
                        </div>
                    @else
                        <x-ui.input name="form.specialty" label="تخصص اصلی (به اعضا نمایش داده می‌شود)" placeholder="مثلاً مشاور ازدواج و خانواده"/>
                        <fieldset>
                            <legend class="mb-2 text-sm font-semibold text-stone-700">حوزه‌های کاری</legend>
                            <div class="grid gap-2 sm:grid-cols-2">
                                @foreach ($specialties as $key => $label)
                                    <label class="flex items-center gap-2 rounded-lg border border-stone-200 px-3 py-2 text-sm has-[:checked]:border-brand-600 has-[:checked]:bg-brand-50/60">
                                        <input type="checkbox" wire:model="form.expertise" value="{{ $key }}" class="size-4 rounded border-stone-300 text-brand-700">{{ $label }}
                                    </label>
                                @endforeach
                            </div>
                            @error('form.expertise')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                        </fieldset>
                        <fieldset>
                            <legend class="mb-2 text-sm font-semibold text-stone-700">زبان‌های مشاوره</legend>
                            <div class="flex flex-wrap gap-2">
                                @foreach ($languages as $key => $label)
                                    <label class="flex items-center gap-2 rounded-lg border border-stone-200 px-3 py-2 text-sm has-[:checked]:border-brand-600 has-[:checked]:bg-brand-50/60">
                                        <input type="checkbox" wire:model="form.languages" value="{{ $key }}" class="size-4 rounded border-stone-300 text-brand-700">{{ $label }}
                                    </label>
                                @endforeach
                            </div>
                            @error('form.languages')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                        </fieldset>
                        <x-ui.textarea name="form.qualifications" label="سوابق تحصیلی و حرفه‌ای" rows="3" maxlength="2000"/>
                        <x-ui.textarea name="form.bio" label="معرفی برای اعضا" rows="4" maxlength="2000" hint="رویکرد درمانی و تجربه مشاور. شماره تماس یا نشانی شخصی ننویسید."/>
                        <div>
                            <p class="text-sm font-semibold text-stone-700">عکس مشاور (اختیاری)</p>
                            <div class="mt-2 flex flex-wrap items-center gap-4">
                                @if ($counselor?->photo_path)
                                    <img src="{{ route('counseling.photo', $counselor) }}?v={{ md5($counselor->photo_path) }}" alt="عکس {{ $counselor->fullName() }}" class="size-16 rounded-full border border-stone-200 object-cover">
                                @endif
                                <div>
                                    <label for="photo-input" class="sr-only">انتخاب عکس</label>
                                    <input id="photo-input" type="file" wire:model="photo" accept="image/jpeg,image/png,image/webp"
                                        class="block text-sm text-stone-600 file:me-3 file:rounded-lg file:border-0 file:bg-brand-50 file:px-4 file:py-2 file:font-semibold file:text-brand-800 hover:file:bg-brand-100">
                                    <p wire:loading wire:target="photo" class="mt-1 text-xs text-stone-500">در حال ذخیره…</p>
                                    @error('photo')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                                </div>
                            </div>
                        </div>
                    @endif
                </fieldset>
                <div class="mt-6 flex flex-wrap justify-between gap-2 border-t border-stone-100 pt-4">
                    <x-ui.button variant="ghost" wire:click="goTo({{ $step - 1 }})" :disabled="$step === 1">مرحله قبل</x-ui.button>
                    @unless ($locked)
                        <div class="flex flex-wrap gap-2">
                            @if ($counselor)<x-ui.button variant="secondary" wire:click="save(false)" target="save">ذخیره پیش‌نویس</x-ui.button>@endif
                            <x-ui.button type="submit" target="save">{{ $counselor ? 'ذخیره و ادامه' : 'ثبت و ادامه' }}</x-ui.button>
                        </div>
                    @else
                        <x-ui.button variant="secondary" wire:click="goTo({{ $step + 1 }})">مرحله بعد</x-ui.button>
                    @endunless
                </div>
            </form>
        @elseif ($step === 3)
            <p class="mb-4 text-sm leading-7 text-stone-600">مدارک مشاور فقط برای کارشناسان هم‌مانا و مدیران مرکز قابل مشاهده است.</p>
            @include('counseling.partials.documents', ['rows' => $documentRows, 'editable' => ! $locked])
            <div class="mt-6 flex justify-between border-t border-stone-100 pt-4">
                <x-ui.button variant="ghost" wire:click="goTo(2)">مرحله قبل</x-ui.button>
                <x-ui.button wire:click="goTo(4)">مرحله بعد</x-ui.button>
            </div>
        @else
            @if ($status->value === 'approved')
                <x-ui.alert tone="success" title="این مشاور تأیید شده است">روش‌های مشاوره و ساعات کاری را تنظیم کنید تا برای رزرو نمایش داده شود.</x-ui.alert>
            @elseif ($status->isPending())
                <x-ui.alert tone="info" title="در صف بررسی">نتیجه با اعلان به مدیران مرکز اطلاع داده می‌شود.</x-ui.alert>
            @elseif ($missing !== [])
                <x-ui.alert tone="warning" title="پیش از ارسال این موارد را کامل کنید">
                    <ul class="mt-1 list-disc space-y-0.5 ps-5">@foreach ($missing as $item)<li>{{ $item }}</li>@endforeach</ul>
                </x-ui.alert>
            @elseif ($counselor->center->status->value !== 'approved')
                <x-ui.alert tone="info" title="اطلاعات ذخیره شد. پس از تأیید مرکز، پرونده را برای بررسی ارسال کنید."/>
            @else
                <x-ui.alert tone="success" title="آماده ارسال برای بررسی"/>
            @endif
            @error('submit')<x-ui.alert tone="danger" class="mt-4">{{ $message }}</x-ui.alert>@enderror
            <div class="mt-6 flex flex-wrap justify-between gap-2 border-t border-stone-100 pt-4">
                <x-ui.button variant="ghost" wire:click="goTo(3)">مرحله قبل</x-ui.button>
                <div class="flex flex-wrap gap-2">
                    @if ($status->value === 'approved')
                        <x-ui.button variant="secondary" :href="$adminMode ? route('admin.counseling.counselor.schedule', $counselor) : route('center.counselors.schedule', $counselor)" icon="clock">روش‌ها و ساعات کاری</x-ui.button>
                    @endif
                    @if ($status->isEditable())
                        <x-ui.button wire:click="submit" target="submit" :disabled="$missing !== [] || $counselor->center->status->value !== 'approved'" icon="check">{{ $status->value === 'draft' ? 'ارسال برای بررسی' : 'ارسال دوباره برای بررسی' }}</x-ui.button>
                    @endif
                </div>
            </div>
            <h3 class="mt-8 mb-3 font-bold text-stone-800">سابقه بررسی</h3>
            @include('counseling.partials.history', ['events' => $counselor->events, 'internal' => $adminMode])
        @endif
    </x-ui.card>
</div>
