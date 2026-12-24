<div>
    <x-ui.page-header :title="'روش‌ها و ساعات کاری: '.$counselor->displayName()" description="برای هر روش مشاوره مدت جلسه و فاصله بین جلسه‌ها را تعیین و بازه‌های کاری هفتگی را تعریف کنید. نوبت‌ها از روی همین برنامه ساخته می‌شوند.">
        <x-ui.badge :tone="$bookable ? 'success' : 'neutral'">{{ $bookable ? 'قابل رزرو برای اعضا' : 'هنوز قابل رزرو نیست' }}</x-ui.badge>
    </x-ui.page-header>
    <p class="mb-4 text-sm"><a href="{{ $backUrl }}" class="font-semibold text-brand-700 hover:underline">← بازگشت</a></p>
    @if ($notice)<x-ui.alert tone="success" class="mb-4">{{ $notice }}</x-ui.alert>@endif
    @unless ($bookable)
        <x-ui.alert tone="info" class="mb-4">مشاور وقتی برای اعضا نمایش داده می‌شود که تأیید شده و فعال باشد، مرکز تأییدشده باشد، دست‌کم یک روش مشاوره روشن باشد و در بازه رزرو نوبت آزاد داشته باشد.</x-ui.alert>
    @endunless

    {{-- Consultation methods --}}
    <div class="mb-6 grid gap-6 lg:grid-cols-2">
        @foreach ($offered as $m)
            @php $f = $methods[$m->value]; $k = 'methods.'.$m->value; @endphp
            <x-ui.card :title="'مشاوره '.$m->label()" wire:key="method-{{ $m->value }}">
                <form wire:submit="saveMethod('{{ $m->value }}')" class="space-y-4" novalidate>
                    <label class="flex items-center gap-2 font-semibold text-stone-800">
                        <input type="checkbox" wire:model.live="{{ $k }}.is_enabled" class="size-4 rounded border-stone-300 text-brand-700">
                        ارائه مشاوره {{ $m->label() }} توسط این مشاور
                    </label>
                    <div class="grid gap-4 sm:grid-cols-3">
                        <x-ui.input :name="$k.'.session_minutes'" label="مدت جلسه (دقیقه)" type="number" ltr min="15" max="180"/>
                        <x-ui.input :name="$k.'.buffer_minutes'" label="فاصله بین جلسه‌ها" type="number" ltr min="0" max="60"/>
                        <x-ui.input :name="$k.'.fee_toman'" label="هزینه (تومان، اختیاری)" ltr inputmode="numeric" hint="فقط برای اطلاع عضو؛ پرداختی در هم‌مانا انجام نمی‌شود."/>
                    </div>
                    @if ($m->value === 'in_person')
                        <fieldset class="space-y-2">
                            <legend class="text-sm font-semibold text-stone-700">محل جلسه</legend>
                            <label class="flex items-center gap-2 text-sm"><input type="radio" wire:model.live="{{ $k }}.location_mode" value="center" class="size-4 border-stone-300 text-brand-700">نشانی ثبت‌شده مرکز</label>
                            <label class="flex items-center gap-2 text-sm"><input type="radio" wire:model.live="{{ $k }}.location_mode" value="custom" class="size-4 border-stone-300 text-brand-700">نشانی دیگر (مثلاً شعبه)</label>
                        </fieldset>
                        @if (($f['location_mode'] ?? 'center') === 'custom')
                            <x-ui.textarea :name="$k.'.location_address'" label="نشانی محل جلسه" rows="2" maxlength="300" hint="پیش از رزرو به عضو نمایش داده می‌شود."/>
                        @endif
                    @else
                        <x-ui.select :name="$k.'.online_provider'" label="روش برگزاری" :options="$providers" :placeholder="null"/>
                        <x-ui.input :name="$k.'.meeting_link'" label="پیوند اتاق جلسه" ltr placeholder="https://" hint="فقط پس از تأیید نوبت و فقط به عضو همان نوبت نمایش داده می‌شود."/>
                    @endif
                    <x-ui.button type="submit" size="sm" target="saveMethod">ذخیره</x-ui.button>
                </form>
            </x-ui.card>
        @endforeach
        @if ($offered === [])
            <x-ui.alert tone="warning">در حال حاضر هیچ روش مشاوره‌ای توسط هم‌مانا فعال نیست.</x-ui.alert>
        @endif
    </div>

    {{-- Weekly hours --}}
    <x-ui.card title="ساعات کاری هفتگی" class="mb-6">
        <div class="mb-5 overflow-x-auto">
            <table class="w-full min-w-[36rem] text-sm">
                <thead><tr class="border-b border-stone-200 text-start text-stone-500"><th class="py-2 text-start font-semibold">روز</th><th class="py-2 text-start font-semibold">ساعت</th><th class="py-2 text-start font-semibold">روش</th><th class="py-2 text-start font-semibold">اعتبار</th><th></th></tr></thead>
                <tbody>
                    @forelse ($counselor->availabilities as $a)
                        <tr class="border-b border-stone-100" wire:key="av-{{ $a->id }}">
                            <td class="py-2 font-semibold">{{ $weekdays[$a->weekday] }}</td>
                            <td class="py-2" dir="ltr">{{ fa_num(substr($a->starts_at, 0, 5)) }} – {{ fa_num(substr($a->ends_at, 0, 5)) }}</td>
                            <td class="py-2">{{ collect($a->methods)->map(fn ($m) => \App\Modules\Counseling\Enums\ConsultationMethod::from($m)->label())->join(' و ') }}</td>
                            <td class="py-2 text-stone-500">{{ $a->effective_from || $a->effective_until ? ($a->effective_from ? 'از '.fa_date($a->effective_from) : '').' '.($a->effective_until ? 'تا '.fa_date($a->effective_until) : '') : 'همیشگی' }}</td>
                            <td class="py-2 text-end"><button type="button" wire:click="removeInterval({{ $a->id }})" wire:confirm="این بازه حذف شود؟ نوبت‌های ثبت‌شده تغییر نمی‌کنند." class="font-semibold text-red-700 hover:underline">حذف</button></td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="py-4 text-center text-stone-500">هنوز بازه‌ای تعریف نشده است.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <form wire:submit="addInterval" class="space-y-4 rounded-xl bg-stone-50 p-4" novalidate>
            <p class="font-semibold text-stone-800">افزودن بازه</p>
            <div class="grid gap-4 sm:grid-cols-3">
                <x-ui.select name="interval.weekday" label="روز هفته" :options="$weekdays" :placeholder="null"/>
                <x-ui.input name="interval.starts_at" label="از ساعت" type="time" ltr/>
                <x-ui.input name="interval.ends_at" label="تا ساعت" type="time" ltr/>
            </div>
            <fieldset>
                <legend class="mb-1 text-sm font-semibold text-stone-700">روش‌های این بازه</legend>
                <div class="flex flex-wrap gap-3">
                    @foreach ($offered as $m)
                        <label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model="interval.methods" value="{{ $m->value }}" class="size-4 rounded border-stone-300 text-brand-700">{{ $m->label() }}</label>
                    @endforeach
                </div>
                @error('interval.methods')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
            </fieldset>
            <div class="grid gap-4 sm:grid-cols-2">
                <x-ui.input name="interval.from" label="معتبر از تاریخ (اختیاری)" ltr placeholder="۱۴۰۵/۰۳/۰۱"/>
                <x-ui.input name="interval.until" label="معتبر تا تاریخ (اختیاری)" ltr placeholder="۱۴۰۵/۰۶/۳۱" hint="برای برنامه موقت، بازه تاریخ را وارد کنید."/>
            </div>
            <x-ui.button type="submit" size="sm" icon="plus" target="addInterval">افزودن بازه</x-ui.button>
        </form>
    </x-ui.card>

    <div class="grid gap-6 lg:grid-cols-2">
        {{-- Dated exceptions --}}
        <x-ui.card title="مرخصی، غیبت و ساعات اضافه">
            <ul class="mb-5 space-y-2 text-sm">
                @forelse ($exceptions as $e)
                    <li class="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-stone-50 px-3 py-2" wire:key="ex-{{ $e->id }}">
                        <span>
                            <x-ui.badge :tone="$e->kind === 'closed' ? 'danger' : 'success'">{{ $e->kind === 'closed' ? ($e->counselor_id ? 'تعطیل / مرخصی' : 'تعطیلی مرکز') : 'ساعات اضافه' }}</x-ui.badge>
                            {{ fa_date($e->starts_at, 'j F Y H:i') }} تا {{ fa_date($e->ends_at, 'j F Y H:i') }}@if ($e->reason) · {{ $e->reason }}@endif
                        </span>
                        @if ($e->counselor_id)
                            <button type="button" wire:click="removeException({{ $e->id }})" wire:confirm="حذف شود؟" class="font-semibold text-red-700 hover:underline">حذف</button>
                        @endif
                    </li>
                @empty
                    <li class="text-stone-500">موردی ثبت نشده است.</li>
                @endforelse
            </ul>
            <form wire:submit="addException" class="space-y-4 rounded-xl bg-stone-50 p-4" novalidate>
                <fieldset class="flex flex-wrap gap-4">
                    <legend class="sr-only">نوع</legend>
                    <label class="flex items-center gap-2 text-sm"><input type="radio" wire:model.live="exception.kind" value="closed" class="size-4 border-stone-300 text-brand-700">مرخصی یا غیبت (بدون نوبت)</label>
                    <label class="flex items-center gap-2 text-sm"><input type="radio" wire:model.live="exception.kind" value="extra" class="size-4 border-stone-300 text-brand-700">ساعات کاری اضافه</label>
                </fieldset>
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-ui.input name="exception.from_date" label="از تاریخ" ltr placeholder="۱۴۰۵/۰۲/۱۵"/>
                    <x-ui.input name="exception.from_time" label="از ساعت (اختیاری)" type="time" ltr/>
                    <x-ui.input name="exception.to_date" label="تا تاریخ (خالی = همان روز)" ltr/>
                    <x-ui.input name="exception.to_time" label="تا ساعت (اختیاری)" type="time" ltr/>
                </div>
                @if ($exception['kind'] === 'extra')
                    <div class="flex flex-wrap gap-3">
                        @foreach ($offered as $m)
                            <label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model="exception.methods" value="{{ $m->value }}" class="size-4 rounded border-stone-300 text-brand-700">{{ $m->label() }}</label>
                        @endforeach
                    </div>
                    @error('exception.methods')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
                @endif
                <x-ui.input name="exception.reason" label="توضیح (اختیاری)" maxlength="200"/>
                <x-ui.button type="submit" size="sm" target="addException">ثبت</x-ui.button>
            </form>
        </x-ui.card>

        {{-- Preview --}}
        <x-ui.card title="پیش‌نمایش نوبت‌های آزاد (هفت روز اول)">
            <div class="mb-4 flex gap-2">
                @foreach ($offered as $m)
                    <button type="button" wire:click="$set('previewMethod', '{{ $m->value }}')" class="rounded-full px-3 py-1 text-sm font-semibold {{ $previewMethod === $m->value ? 'bg-brand-700 text-white' : 'bg-stone-100 text-stone-600' }}">{{ $m->label() }}</button>
                @endforeach
            </div>
            @forelse ($preview as $date => $slots)
                <div class="mb-3" wire:key="pv-{{ $date }}">
                    <p class="text-sm font-semibold text-stone-800">{{ fa_date(\Carbon\CarbonImmutable::parse($date), 'l j F') }}</p>
                    <div class="mt-1 flex flex-wrap gap-1.5">
                        @foreach ($slots as $s)<span class="rounded-md bg-brand-50 px-2 py-0.5 text-xs text-brand-800" dir="ltr">{{ fa_num($s->format('H:i')) }}</span>@endforeach
                    </div>
                </div>
            @empty
                <p class="text-sm text-stone-500">با این تنظیمات نوبت آزادی ساخته نمی‌شود.</p>
            @endforelse
        </x-ui.card>
    </div>
</div>
