<div>
    <x-ui.page-header :title="$adminMode ? 'ویرایش مرکز: '.$center->name : ($center->status->value === 'approved' ? 'پروفایل مرکز' : 'درخواست عضویت مرکز')"
        :description="$center->status->value === 'approved' && ! $adminMode ? 'اطلاعات رسمی تأییدشده قفل است؛ برای تغییر آن با پشتیبانی هم‌مانا تماس بگیرید. بقیه اطلاعات را هر زمان می‌توانید به‌روز کنید.' : 'اطلاعات را مرحله‌به‌مرحله وارد کنید. هر مرحله جداگانه ذخیره می‌شود و می‌توانید بعداً ادامه دهید.'">
        <x-ui.badge :tone="$center->status->tone()">{{ $center->status->label() }}</x-ui.badge>
    </x-ui.page-header>

    @if ($adminMode)
        <p class="mb-4 text-sm"><a href="{{ route('admin.counseling.center', $center) }}" class="font-semibold text-brand-700 hover:underline">← بازگشت به بررسی مرکز</a></p>
    @endif
    @if ($notice)<x-ui.alert tone="success" class="mb-4">{{ $notice }}</x-ui.alert>@endif
    @if ($center->review_message && in_array($center->status->value, ['needs_info', 'rejected', 'suspended'], true))
        <x-ui.alert :tone="$center->status->value === 'needs_info' ? 'warning' : 'danger'" title="پیام کارشناس هم‌مانا" class="mb-4">{{ branded_text($center->review_message) }}</x-ui.alert>
    @endif
    @if ($locked)
        <x-ui.alert tone="info" class="mb-4">{{ $center->status->value === 'suspended' ? 'فعالیت مرکز تعلیق شده و اطلاعات آن قابل تغییر نیست.' : 'درخواست شما در حال بررسی است؛ تا اعلام نتیجه امکان ویرایش نیست.' }}</x-ui.alert>
    @endif

    <x-ui.card>
        <nav aria-label="مراحل درخواست" class="mb-6 overflow-x-auto">
            <ol class="flex min-w-max gap-2">
                @foreach ($steps as $i => $label)
                    @php $n = $i + 1; @endphp
                    <li>
                        <button type="button" wire:click="goTo({{ $n }})" @if ($n === $step) aria-current="step" @endif
                            class="flex items-center gap-2 rounded-full px-3 py-1.5 text-sm font-semibold transition {{ $n === $step ? 'bg-brand-700 text-white' : 'bg-stone-100 text-stone-600 hover:bg-stone-200' }}">
                            <span class="grid size-6 place-items-center rounded-full {{ $n === $step ? 'bg-white/20' : 'bg-white' }} text-xs">{{ fa_num($n) }}</span>{{ $label }}
                        </button>
                    </li>
                @endforeach
            </ol>
        </nav>

        @if ($step <= 3)
            <form wire:submit="save" novalidate>
                <fieldset @disabled($locked) class="space-y-5">
                    @if ($step === 1)
                        <fieldset @disabled($officialLocked) class="space-y-5">
                            <x-ui.input name="form.name" label="نام رسمی مرکز" maxlength="150"/>
                            <div class="grid gap-5 sm:grid-cols-2">
                                <x-ui.select name="form.center_type" label="نوع مرکز" :options="$types"/>
                                <x-ui.input name="form.license_no" label="شماره پروانه / مجوز فعالیت" ltr/>
                                <x-ui.input name="form.license_issuer" label="مرجع صدور پروانه" placeholder="مثلاً سازمان نظام روان‌شناسی و مشاوره"/>
                                <x-ui.input name="expires" label="تاریخ پایان اعتبار پروانه (اختیاری)" ltr placeholder="۱۴۰۵/۱۲/۲۹" hint="تاریخ شمسی؛ اگر پروانه تاریخ انقضا ندارد خالی بگذارید."/>
                            </div>
                        </fieldset>
                        <fieldset>
                            <legend class="mb-2 text-sm font-semibold text-stone-700">حوزه‌های تخصصی مرکز</legend>
                            <div class="grid gap-2 sm:grid-cols-2">
                                @foreach ($specialties as $key => $label)
                                    <label class="flex items-center gap-2 rounded-lg border border-stone-200 px-3 py-2 text-sm has-[:checked]:border-brand-600 has-[:checked]:bg-brand-50/60">
                                        <input type="checkbox" wire:model="form.specialties" value="{{ $key }}" class="size-4 rounded border-stone-300 text-brand-700">{{ $label }}
                                    </label>
                                @endforeach
                            </div>
                            @error('form.specialties')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                        </fieldset>
                    @elseif ($step === 2)
                        <div class="grid gap-5 sm:grid-cols-2">
                            <x-ui.input name="form.phone" label="تلفن ثابت مرکز" ltr inputmode="tel" placeholder="02112345678"/>
                            <x-ui.input name="form.email" label="ایمیل (اختیاری)" type="email" ltr/>
                            <x-ui.select name="province_id" label="استان" :options="$provinces->pluck('name', 'id')->all()" live/>
                            <x-ui.select name="form.city_id" label="شهر" :options="$cities->pluck('name', 'id')->all()" :disabled="$province_id === ''"
                                :placeholder="$province_id === '' ? 'ابتدا استان را انتخاب کنید' : 'انتخاب کنید'" wire:key="center-cities-{{ $province_id }}"/>
                        </div>
                        <x-ui.textarea name="form.address" label="نشانی کامل" rows="2" maxlength="300"/>
                        <div class="grid gap-5 sm:grid-cols-2">
                            <x-ui.input name="form.postal_code" label="کد پستی (اختیاری)" ltr inputmode="numeric" maxlength="10"/>
                            <x-ui.input name="form.website" label="وب‌سایت (اختیاری)" ltr placeholder="https://"/>
                        </div>
                    @else
                        <div class="grid gap-5 sm:grid-cols-3">
                            <x-ui.input name="form.representative_name" label="نام و نام خانوادگی نماینده"/>
                            <x-ui.input name="form.representative_position" label="سمت" placeholder="مثلاً مدیر مسئول"/>
                            <x-ui.input name="form.representative_mobile" label="موبایل نماینده" ltr inputmode="tel"/>
                        </div>
                        <x-ui.textarea name="form.description" label="معرفی مرکز (به اعضا نمایش داده می‌شود)" rows="5" maxlength="2000" hint="خدمات، رویکرد و سابقه مرکز. از نوشتن شماره تماس شخصی خودداری کنید."/>
                        <div>
                            <p class="text-sm font-semibold text-stone-700">نشان (لوگو) مرکز — اختیاری</p>
                            <div class="mt-2 flex flex-wrap items-center gap-4">
                                @if ($center->logo_path)
                                    <img src="{{ route('counseling.logo', $center) }}?v={{ md5($center->logo_path) }}" alt="نشان {{ $center->name }}" class="size-16 rounded-xl border border-stone-200 object-cover">
                                @endif
                                <div>
                                    <label for="logo-input" class="sr-only">انتخاب نشان</label>
                                    <input id="logo-input" type="file" wire:model="logo" accept="image/jpeg,image/png,image/webp"
                                        class="block text-sm text-stone-600 file:me-3 file:rounded-lg file:border-0 file:bg-brand-50 file:px-4 file:py-2 file:font-semibold file:text-brand-800 hover:file:bg-brand-100">
                                    <p wire:loading wire:target="logo" class="mt-1 text-xs text-stone-500">در حال ذخیره…</p>
                                    @error('logo')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                                </div>
                            </div>
                        </div>
                    @endif
                </fieldset>

                <div class="mt-6 flex flex-wrap justify-between gap-2 border-t border-stone-100 pt-4">
                    <x-ui.button variant="ghost" wire:click="goTo({{ $step - 1 }})" :disabled="$step === 1">مرحله قبل</x-ui.button>
                    @unless ($locked)
                        <div class="flex flex-wrap gap-2">
                            <x-ui.button variant="secondary" wire:click="save(false)" target="save">ذخیره پیش‌نویس</x-ui.button>
                            <x-ui.button type="submit" target="save">ذخیره و ادامه</x-ui.button>
                        </div>
                    @else
                        <x-ui.button variant="secondary" wire:click="goTo({{ $step + 1 }})">مرحله بعد</x-ui.button>
                    @endunless
                </div>
            </form>
        @elseif ($step === 4)
            <p class="mb-4 text-sm leading-7 text-stone-600">مدارک فقط برای کارشناسان هم‌مانا و مدیران مرکز شما قابل مشاهده است و هرگز به اعضا نمایش داده نمی‌شود.</p>
            @include('counseling.partials.documents', ['rows' => $documentRows, 'editable' => ! $locked])
            <div class="mt-6 flex justify-between border-t border-stone-100 pt-4">
                <x-ui.button variant="ghost" wire:click="goTo(3)">مرحله قبل</x-ui.button>
                <x-ui.button wire:click="goTo(5)">مرحله بعد</x-ui.button>
            </div>
        @else
            @if ($center->status->value === 'approved')
                <x-ui.alert tone="success" title="مرکز شما تأیید شده است">از بخش «مشاوران» مشاوران مرکز را ثبت و برای بررسی ارسال کنید.</x-ui.alert>
            @elseif ($center->status->isPending())
                <x-ui.alert tone="info" title="درخواست در صف بررسی است">ارسال: {{ fa_date($center->submitted_at, 'j F Y، H:i') }}. نتیجه با پیامک و اعلان اطلاع داده می‌شود.</x-ui.alert>
            @elseif ($missing !== [])
                <x-ui.alert tone="warning" title="پیش از ارسال این موارد را کامل کنید">
                    <ul class="mt-1 list-disc space-y-0.5 ps-5">@foreach ($missing as $item)<li>{{ $item }}</li>@endforeach</ul>
                </x-ui.alert>
            @else
                <x-ui.alert tone="success" title="درخواست آماده ارسال است">پس از ارسال، تا اعلام نتیجه امکان ویرایش نیست.</x-ui.alert>
            @endif
            @error('submit')<x-ui.alert tone="danger" class="mt-4">{{ $message }}</x-ui.alert>@enderror

            <div class="mt-6 flex flex-wrap justify-between gap-2 border-t border-stone-100 pt-4">
                <x-ui.button variant="ghost" wire:click="goTo(4)">مرحله قبل</x-ui.button>
                @if ($canSubmit)
                    <x-ui.button wire:click="submit" target="submit" :disabled="$missing !== []" icon="check">{{ $center->status->value === 'draft' ? 'ارسال برای بررسی' : 'ارسال دوباره برای بررسی' }}</x-ui.button>
                @endif
            </div>

            <h3 class="mt-8 mb-3 font-bold text-stone-800">سابقه درخواست</h3>
            @include('counseling.partials.history', ['events' => $center->events, 'internal' => $adminMode])
        @endif
    </x-ui.card>
</div>
