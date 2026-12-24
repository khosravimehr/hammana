<div>
    <x-ui.page-header title="پروفایل من" description="اطلاعات را مرحله به مرحله تکمیل کنید؛ هر مرحله جداگانه ذخیره می‌شود.">
        @if ($profile->isComplete())
            <x-ui.badge tone="success" class="text-sm"><x-ui.icon name="check" class="size-4"/>پروفایل کامل است</x-ui.badge>
        @else
            <x-ui.badge tone="warning" class="text-sm">پروفایل ناقص</x-ui.badge>
        @endif
    </x-ui.page-header>

    @if ($missing !== [])
        <x-ui.alert tone="warning" class="mb-6" title="برای کامل شدن پروفایل این موارد مانده است">
            {{ implode('، ', $missing) }}
        </x-ui.alert>
    @endif

    {{-- Step navigation (each step can be opened directly) --}}
    <nav aria-label="مراحل پروفایل" class="mb-6 overflow-x-auto">
        <ol class="flex min-w-max gap-2">
            @foreach ($steps as $i => $label)
                @php $n = $i + 1; $active = $n === $step; @endphp
                <li>
                    <button type="button" wire:click="goTo({{ $n }})" @if ($active) aria-current="step" @endif @class([
                        'flex items-center gap-2 rounded-xl border px-3.5 py-2 text-sm font-semibold transition',
                        'border-brand-700 bg-brand-700 text-white shadow-sm' => $active,
                        'border-stone-200 bg-white text-stone-600 hover:border-stone-300 hover:text-stone-900' => ! $active,
                    ])>
                        <span @class(['grid size-6 place-items-center rounded-full text-xs', 'bg-gold-400 text-stone-900' => $active, 'bg-stone-100' => ! $active])>{{ fa_num($n) }}</span>
                        {{ $label }}
                    </button>
                </li>
            @endforeach
        </ol>
    </nav>

    @if ($notice)
        <x-ui.alert tone="success" class="mb-6">{{ $notice }}</x-ui.alert>
    @endif

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="lg:col-span-2">
            @if ($step === 1)
                <x-ui.card title="اطلاعات پایه" description="نام و تاریخ تولد باید با کارت ملی یکسان باشد؛ در احراز هویت تطبیق داده می‌شود.">
                    <form wire:submit="saveBasics" class="space-y-5" novalidate>
                        @if ($identityLocked)
                            <x-ui.alert tone="info">
                                هویت شما تأیید شده است؛ نام، جنسیت و تاریخ تولد قفل شده‌اند. برای اصلاح با پشتیبانی تماس بگیرید.
                            </x-ui.alert>
                        @endif

                        <div class="grid gap-5 sm:grid-cols-2">
                            <x-ui.input name="first_name" label="نام" autocomplete="given-name" :disabled="$identityLocked"/>
                            <x-ui.input name="last_name" label="نام خانوادگی" autocomplete="family-name" :disabled="$identityLocked"
                                hint="نام خانوادگی به دیگر اعضا نمایش داده نمی‌شود."/>
                        </div>

                        <fieldset class="space-y-1.5">
                            <legend class="text-sm font-semibold text-stone-700">جنسیت</legend>
                            <div class="grid grid-cols-2 gap-3">
                                @foreach ($genders as $value => $label)
                                    <label @class([
                                        'flex cursor-pointer items-center justify-center gap-2 rounded-xl border px-4 py-3 text-sm font-semibold transition has-[:checked]:border-brand-600 has-[:checked]:bg-brand-50 has-[:checked]:text-brand-800',
                                        'border-stone-300 bg-white text-stone-700 hover:border-stone-400' => true,
                                        'cursor-not-allowed opacity-60' => $identityLocked,
                                    ])>
                                        <input type="radio" wire:model="gender" value="{{ $value }}" class="sr-only" @disabled($identityLocked)>
                                        {{ $label }}
                                    </label>
                                @endforeach
                            </div>
                            @error('gender')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
                        </fieldset>

                        <fieldset class="space-y-1.5">
                            <legend class="text-sm font-semibold text-stone-700">تاریخ تولد</legend>
                            <div class="grid grid-cols-3 gap-3">
                                <select wire:model="birth_day" aria-label="روز" class="field @error('birth_day') field-invalid @enderror" @disabled($identityLocked)>
                                    <option value="">روز</option>
                                    @for ($d = 1; $d <= 31; $d++)<option value="{{ $d }}">{{ fa_num($d) }}</option>@endfor
                                </select>
                                <select wire:model="birth_month" aria-label="ماه" class="field @error('birth_month') field-invalid @enderror" @disabled($identityLocked)>
                                    <option value="">ماه</option>
                                    @foreach ($months as $i => $month)<option value="{{ $i + 1 }}">{{ $month }}</option>@endforeach
                                </select>
                                <select wire:model="birth_year" aria-label="سال" class="field @error('birth_year') field-invalid @enderror" @disabled($identityLocked)>
                                    <option value="">سال</option>
                                    @foreach ($years as $year)<option value="{{ $year }}">{{ fa_num((string) $year) }}</option>@endforeach
                                </select>
                            </div>
                            @foreach (['birth_day', 'birth_month', 'birth_year'] as $f)
                                @error($f)<p class="text-sm text-red-600">{{ $message }}</p>@enderror
                            @endforeach
                            <p class="text-sm text-stone-500">تاریخ تولد به دیگران نمایش داده نمی‌شود؛ فقط سن شما دیده می‌شود.</p>
                        </fieldset>

                        <div class="grid gap-5 sm:grid-cols-2">
                            <x-ui.select name="marital_status" label="وضعیت تأهل" :options="$maritalStatuses"/>
                            <x-ui.input name="height_cm" label="قد (سانتی‌متر)" ltr inputmode="numeric" maxlength="3" placeholder="۱۷۰"/>
                        </div>

                        <div class="flex justify-end border-t border-stone-100 pt-5">
                            <x-ui.button type="submit" target="saveBasics">ذخیره و ادامه</x-ui.button>
                        </div>
                    </form>
                </x-ui.card>
            @elseif ($step === 2)
                <x-ui.card title="محل زندگی و کار">
                    <form wire:submit="saveLocation" class="space-y-5" novalidate>
                        <div class="grid gap-5 sm:grid-cols-2">
                            <x-ui.select name="province_id" label="استان" :options="$provinces->pluck('name', 'id')->all()" live/>
                            <x-ui.select name="city_id" label="شهر" :options="$cities->pluck('name', 'id')->all()"
                                :placeholder="$province_id === '' ? 'ابتدا استان را انتخاب کنید' : 'انتخاب کنید'" :disabled="$province_id === ''"
                                wire:key="cities-{{ $province_id }}"/>
                        </div>
                        <x-ui.select name="education" label="آخرین مدرک تحصیلی" :options="$educations"/>
                        <x-ui.input name="occupation" label="شغل" placeholder="مثلاً مهندس نرم‌افزار، معلم، دانشجو" maxlength="100"/>

                        <div class="flex justify-between border-t border-stone-100 pt-5">
                            <x-ui.button variant="ghost" wire:click="goTo(1)">مرحله قبل</x-ui.button>
                            <x-ui.button type="submit" target="saveLocation">ذخیره و ادامه</x-ui.button>
                        </div>
                    </form>
                </x-ui.card>
            @elseif ($step === 3)
                <x-ui.card title="درباره من" description="هرچه دقیق‌تر بنویسید، معرفی‌ها هم دقیق‌تر می‌شوند. شماره تماس و شناسه شبکه‌های اجتماعی ننویسید.">
                    <form wire:submit="saveAbout" class="space-y-5" novalidate>
                        <x-ui.textarea name="bio" label="معرفی کوتاه" maxlength="1500" rows="4" placeholder="کمی از خودتان، علایق و ارزش‌هایتان بنویسید."/>
                        <x-ui.textarea name="lifestyle" label="سبک زندگی" maxlength="1000" rows="3" placeholder="روزهایتان چطور می‌گذرد؟ اوقات فراغت، ورزش، سفر…"/>
                        <x-ui.textarea name="expectations" label="انتظارات از ازدواج" maxlength="1000" rows="3" placeholder="به دنبال چه زندگی مشترکی هستید؟"/>

                        @if ($attributeFields->isNotEmpty())
                            <div class="space-y-5 border-t border-stone-100 pt-5">
                                <p class="text-sm font-bold text-stone-800">اطلاعات تکمیلی</p>
                                @foreach ($attributeFields as $attribute)
                                    @php $field = 'extra.'.$attribute->key; $label = $attribute->label.($attribute->is_required ? '' : ' (اختیاری)'); @endphp
                                    <div wire:key="attr-{{ $attribute->id }}">
                                        @switch($attribute->type->value)
                                            @case('select')
                                                <x-ui.select :name="$field" :label="$label" :options="$attribute->optionMap()" :hint="$attribute->help_text"/>
                                                @break
                                            @case('textarea')
                                                <x-ui.textarea :name="$field" :label="$label" rows="3" maxlength="1000" :hint="$attribute->help_text"/>
                                                @break
                                            @case('number')
                                                <x-ui.input :name="$field" :label="$label" type="number" ltr :min="$attribute->min" :max="$attribute->max" :hint="$attribute->help_text"/>
                                                @break
                                            @case('boolean')
                                                <x-ui.select :name="$field" :label="$label" :options="['1' => 'بله', '0' => 'خیر']" :hint="$attribute->help_text"/>
                                                @break
                                            @case('multiselect')
                                                <fieldset class="space-y-1.5">
                                                    <legend class="text-sm font-semibold text-stone-700">{{ $label }}</legend>
                                                    <div class="flex flex-wrap gap-2">
                                                        @foreach ($attribute->optionMap() as $value => $optionLabel)
                                                            <label class="flex cursor-pointer items-center gap-2 rounded-lg border border-stone-300 bg-white px-3 py-1.5 text-sm has-[:checked]:border-brand-600 has-[:checked]:bg-brand-50 has-[:checked]:text-brand-800">
                                                                <input type="checkbox" wire:model="{{ $field }}" value="{{ $value }}" class="size-4 rounded border-stone-300 text-brand-700">{{ $optionLabel }}
                                                            </label>
                                                        @endforeach
                                                    </div>
                                                    @if ($attribute->help_text)<p class="text-sm text-stone-500">{{ $attribute->help_text }}</p>@endif
                                                    @error($field)<p class="text-sm text-red-600">{{ $message }}</p>@enderror
                                                </fieldset>
                                                @break
                                            @default
                                                <x-ui.input :name="$field" :label="$label" maxlength="200" :hint="$attribute->help_text"/>
                                        @endswitch
                                    </div>
                                @endforeach
                            </div>
                        @endif

                        <div class="flex justify-between border-t border-stone-100 pt-5">
                            <x-ui.button variant="ghost" wire:click="goTo(2)">مرحله قبل</x-ui.button>
                            <x-ui.button type="submit" target="saveAbout">ذخیره و ادامه</x-ui.button>
                        </div>
                    </form>
                </x-ui.card>
            @else
                <div class="space-y-6">
                    <x-ui.card title="عکس پروفایل" description="یک عکس واضح و جدید از چهره خودتان. عکس پیش از نمایش، توسط کارشناسان هم‌مانا بررسی می‌شود.">
                        <div class="grid gap-6 sm:grid-cols-[10rem_minmax(0,1fr)]">
                            <div class="space-y-2">
                                <div class="aspect-square overflow-hidden rounded-2xl border border-stone-200 bg-sand-100">
                                    @if ($photo && method_exists($photo, 'isPreviewable') && $photo->isPreviewable() && ! $errors->has('photo'))
                                        <img src="{{ $photo->temporaryUrl() }}" alt="پیش‌نمایش عکس انتخاب‌شده" class="size-full object-cover">
                                    @elseif ($pendingPhoto)
                                        <img src="{{ $pendingPhoto->url('thumb') }}" alt="عکس در انتظار بررسی" class="size-full object-cover">
                                    @elseif ($currentPhoto)
                                        <img src="{{ $currentPhoto->url('thumb') }}" alt="عکس فعلی شما" class="size-full object-cover">
                                    @else
                                        <div class="grid size-full place-items-center text-stone-400"><x-ui.icon name="camera" class="size-10"/></div>
                                    @endif
                                </div>
                                @if ($pendingPhoto)
                                    <x-ui.badge tone="warning">در انتظار بررسی</x-ui.badge>
                                @elseif ($currentPhoto)
                                    <x-ui.badge tone="success">تأییدشده</x-ui.badge>
                                @endif
                            </div>

                            <div class="space-y-4">
                                @if ($rejectedPhoto && ! $pendingPhoto)
                                    <x-ui.alert tone="danger" title="عکس قبلی تأیید نشد">{{ $rejectedPhoto->rejection_reason }}</x-ui.alert>
                                @endif
                                @if ($pendingPhoto && $currentPhoto)
                                    <p class="text-sm leading-7 text-stone-600">تا تأیید عکس تازه، عکس تأییدشده قبلی شما نمایش داده می‌شود.</p>
                                @endif

                                <form wire:submit="uploadPhoto" class="space-y-3" novalidate>
                                    <label for="photo-input" class="block text-sm font-semibold text-stone-700">{{ $currentPhoto || $pendingPhoto ? 'انتخاب عکس جدید' : 'انتخاب عکس' }}</label>
                                    <input id="photo-input" type="file" wire:model="photo" accept="image/jpeg,image/png,image/webp"
                                        class="block w-full text-sm text-stone-600 file:me-3 file:rounded-lg file:border-0 file:bg-brand-50 file:px-4 file:py-2 file:font-semibold file:text-brand-800 hover:file:bg-brand-100">
                                    <div wire:loading wire:target="photo" class="text-sm text-stone-500">در حال آماده‌سازی فایل…</div>
                                    @error('photo')<p class="flex items-start gap-1.5 text-sm text-red-600"><x-ui.icon name="warning" class="mt-0.5 size-4 shrink-0"/>{{ $message }}</p>@enderror
                                    <p class="text-sm text-stone-500">JPG، PNG یا WebP، حداکثر {{ fa_num($maxUploadMb) }} مگابایت. اطلاعات جانبی فایل (مانند موقعیت مکانی) حذف می‌شود.</p>
                                    <div class="flex flex-wrap gap-2">
                                        <x-ui.button type="submit" icon="camera" target="photo,uploadPhoto">ارسال برای بررسی</x-ui.button>
                                        @if ($currentPhoto || $pendingPhoto)
                                            <x-ui.button variant="ghost" icon="trash" class="text-red-600 hover:bg-red-50" wire:click="removePhoto" wire:confirm="عکس پروفایل حذف شود؟" target="removePhoto">حذف عکس</x-ui.button>
                                        @endif
                                    </div>
                                </form>
                            </div>
                        </div>
                    </x-ui.card>

                    <x-ui.card title="چه کسی عکس شما را ببیند؟">
                        <form wire:submit="savePrivacy" class="space-y-3">
                            @foreach ($visibilities as $option)
                                <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-stone-200 p-4 transition has-[:checked]:border-brand-600 has-[:checked]:bg-brand-50/60">
                                    <input type="radio" wire:model="photo_visibility" value="{{ $option->value }}" class="mt-1 size-4 border-stone-300 text-brand-700">
                                    <span>
                                        <span class="block font-semibold text-stone-800">{{ $option->label() }}</span>
                                        <span class="block text-sm leading-7 text-stone-500">{{ $option->description() }}</span>
                                    </span>
                                </label>
                            @endforeach
                            <div class="flex justify-between pt-2">
                                <x-ui.button variant="ghost" wire:click="goTo(3)">مرحله قبل</x-ui.button>
                                <x-ui.button type="submit" variant="secondary" target="savePrivacy">ذخیره تنظیم نمایش</x-ui.button>
                            </div>
                        </form>
                    </x-ui.card>
                </div>
            @endif
        </div>

        <aside class="space-y-4">
            <p class="flex items-center gap-2 text-sm font-bold text-stone-700"><x-ui.icon name="eye" class="size-5 text-brand-600"/>دیگر اعضا شما را این‌طور می‌بینند</p>
            @include('members.partials.profile-card', ['profile' => $profile, 'photo' => $currentPhoto, 'attributeRows' => $previewAttributes])
            <p class="text-xs leading-6 text-stone-500">نام خانوادگی، کد ملی، تاریخ تولد و شماره موبایل شما هرگز به اعضا نمایش داده نمی‌شود. عکس فقط طبق تنظیم بالا دیده می‌شود.</p>
        </aside>
    </div>
</div>
