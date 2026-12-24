<div>
    <a href="{{ route('discover') }}" class="mb-4 inline-flex items-center gap-1 text-sm font-semibold text-brand-700 hover:underline">
        <x-ui.icon name="arrow-left" class="size-4 rotate-180"/>بازگشت به فهرست
    </a>

    @if ($notice)
        <x-ui.alert :tone="$noticeTone" class="mb-6">{{ $notice }}</x-ui.alert>
    @endif

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-4">
            <div class="card overflow-hidden">
                <div class="aspect-square bg-gradient-to-br from-brand-700 to-brand-900">
                    @if ($card['photo'])
                        <img src="{{ $card['photo']->url() }}" alt="عکس {{ $profile->user->first_name }}" class="size-full object-cover">
                    @else
                        <div class="grid size-full place-items-center text-center">
                            <div>
                                <span class="mx-auto grid size-24 place-items-center rounded-full border-4 border-gold-400/40 text-4xl font-extrabold text-white">{{ mb_substr($profile->user->first_name, 0, 1) }}</span>
                                @if ($card['has_hidden_photo'])
                                    <p class="mt-3 px-6 text-sm leading-6 text-brand-100">عکس این عضو فقط برای اعضای احراز هویت‌شده یا پس از پذیرش آشنایی نمایش داده می‌شود.</p>
                                @endif
                            </div>
                        </div>
                    @endif
                </div>
                <div class="space-y-3 p-5">
                    <div class="flex items-baseline justify-between gap-2">
                        <h1 class="text-2xl font-extrabold text-stone-900">{{ $profile->user->first_name }}</h1>
                        <span class="text-stone-500">{{ fa_num($profile->age()) }} ساله</span>
                    </div>
                    <div class="flex flex-wrap gap-1.5">
                        @if ($card['verified'])
                            <x-ui.badge tone="success"><x-ui.icon name="shield" class="size-3.5"/>هویت تأییدشده</x-ui.badge>
                        @else
                            <x-ui.badge tone="warning">احراز هویت نشده</x-ui.badge>
                        @endif
                        <x-ui.badge>{{ $profile->marital_status?->label() }}</x-ui.badge>
                    </div>
                    <div class="grid grid-cols-2 gap-2 pt-2">
                        <x-ui.button size="sm" :variant="$card['favorite'] ? 'secondary' : 'primary'" icon="heart" wire:click="toggleFavorite" target="toggleFavorite">
                            {{ $card['favorite'] ? 'در علاقه‌مندی‌ها' : 'افزودن به علاقه‌مندی‌ها' }}
                        </x-ui.button>
                        <x-ui.button size="sm" variant="ghost" icon="warning" wire:click="$set('showReport', true)">گزارش</x-ui.button>
                    </div>
                    <button type="button" wire:click="$set('showBlock', true)" class="w-full pt-1 text-center text-sm text-stone-500 hover:text-red-600">مسدود کردن این عضو</button>
                </div>
            </div>
            {{-- Introduction request panel --}}
            @php $req = $intro['request']; @endphp
            <section class="card p-5" aria-label="درخواست آشنایی">
                @if ($req && $req->status->value === 'accepted')
                    <p class="flex items-center gap-2 font-bold text-emerald-700"><x-ui.icon name="check-circle"/>آشنایی شما آغاز شده است</p>
                    <p class="mt-2 text-sm leading-7 text-stone-600">از {{ fa_date($req->responded_at, 'j F Y') }}. اگر نمی‌خواهید ادامه دهید، می‌توانید آشنایی را پایان دهید.</p>
                    <button type="button" wire:click="$set('showWithdraw', true)" class="mt-3 text-sm font-semibold text-red-700 hover:underline">پایان دادن به آشنایی</button>
                @elseif ($req && $intro['role'] === 'sender')
                    <p class="flex items-center gap-2 font-bold text-gold-800"><x-ui.icon name="clock"/>درخواست شما در انتظار پاسخ است</p>
                    <p class="mt-2 text-sm leading-7 text-stone-600">مهلت پاسخ تا {{ fa_date($req->expires_at, 'j F') }}. اگر پاسخی نیاید، اعتبار به حساب شما برمی‌گردد.</p>
                    <x-ui.button size="sm" variant="secondary" class="mt-3" wire:click="cancelRequest" wire:confirm="درخواست لغو شود؟ اعتبار آن به حساب شما برمی‌گردد." target="cancelRequest">لغو درخواست</x-ui.button>
                @elseif ($req && $intro['role'] === 'recipient')
                    <p class="flex items-center gap-2 font-bold text-brand-800"><x-ui.icon name="heart"/>{{ $profile->user->first_name }} برای شما درخواست آشنایی فرستاده است</p>
                    <p class="mt-2 text-sm leading-7 text-stone-600">پذیرش یک اعتبار معرفی مصرف می‌کند (اعتبار فعلی شما: {{ fa_num($intro['credits']) }}). مهلت پاسخ تا {{ fa_date($req->expires_at, 'j F') }}.</p>
                    <div class="mt-3 grid grid-cols-2 gap-2">
                        <x-ui.button size="sm" icon="check" wire:click="acceptRequest" target="acceptRequest">پذیرش</x-ui.button>
                        <x-ui.button size="sm" variant="secondary" wire:click="rejectRequest" wire:confirm="درخواست را نمی‌پذیرید؟" target="rejectRequest">نمی‌پذیرم</x-ui.button>
                    </div>
                @elseif ($intro['blocker'])
                    @php $reason = $intro['blocker']->reason; @endphp
                    <p class="font-bold text-stone-800">درخواست آشنایی</p>
                    <p class="mt-2 text-sm leading-7 text-stone-600">{{ $intro['blocker']->userMessage() }}</p>
                    @if ($reason === 'identity')
                        <x-ui.button size="sm" variant="secondary" icon="id-card" class="mt-3" :href="route('identity')">احراز هویت</x-ui.button>
                    @elseif ($reason === 'no_credit')
                        <x-ui.button size="sm" variant="secondary" class="mt-3" :href="route('membership')">تهیه اعتبار</x-ui.button>
                    @elseif ($reason === 'questionnaire')
                        <x-ui.button :href="route('questionnaires.index')" variant="secondary" size="sm" class="mt-3">پرسشنامهٔ پایه</x-ui.button>
                    @elseif ($reason === 'membership')
                        <x-ui.button size="sm" variant="gold" class="mt-3" :href="route('membership')">تهیه بسته عضویت</x-ui.button>
                    @elseif ($reason === 'profile_incomplete')
                        <x-ui.button size="sm" variant="secondary" class="mt-3" :href="route('profile.edit')">تکمیل پروفایل</x-ui.button>
                    @endif
                @else
                    <p class="font-bold text-stone-800">مایل به آشنایی هستید؟</p>
                    <p class="mt-2 text-sm leading-7 text-stone-600">ارسال درخواست یک اعتبار معرفی مصرف می‌کند. اعتبار فعلی شما: <span class="font-bold">{{ fa_num($intro['credits']) }}</span></p>
                    <x-ui.button block class="mt-3" variant="gold" icon="heart" wire:click="$set('showSend', true)">ارسال درخواست آشنایی</x-ui.button>
                @endif
            </section>
        </div>

        <div class="space-y-6 lg:col-span-2">
            @if ($card['compat'])
                <x-ui.card title="هم‌خوانی پایه" description="بر پایهٔ پروفایل و ترجیحات اصلی که هر دو اعلام کرده‌اید.">
                    @if ($card['compat']['band'])
                        <x-slot:actions><x-ui.badge :tone="$card['compat']['tone']" class="text-sm">{{ $card['compat']['band'] }}</x-ui.badge></x-slot:actions>
                    @endif
                    @if ($card['compat']['strengths'] === [] && $card['compat']['differences'] === [])
                        <p class="text-sm leading-7 text-stone-600">هنوز اطلاعات کافی برای توضیح هم‌خوانی نیست. با پاسخ دادن به <a href="{{ route('questionnaires.index') }}" class="font-semibold text-brand-700 underline">پرسشنامه</a>، پیشنهادها دقیق‌تر می‌شوند.</p>
                    @else
                        <ul class="space-y-2.5">
                            @foreach ($card['compat']['strengths'] as $line)
                                <li class="flex items-start gap-2.5 text-sm leading-7 text-stone-700"><x-ui.icon name="check-circle" class="mt-1 size-5 shrink-0 text-emerald-600"/>{{ $line }}</li>
                            @endforeach
                            @foreach ($card['compat']['differences'] as $line)
                                <li class="flex items-start gap-2.5 text-sm leading-7 text-stone-600"><x-ui.icon name="info" class="mt-1 size-5 shrink-0 text-gold-600"/>{{ $line }}</li>
                            @endforeach
                        </ul>
                    @endif
                    <p class="mt-4 border-t border-stone-100 pt-3 text-xs leading-6 text-stone-500">این ارزیابی راهنمایی برای شروع آشنایی است، نه پیش‌بینی قطعی موفقیت ازدواج. تصمیم نهایی با گفت‌وگو و شناخت واقعی شکل می‌گیرد.</p>
                </x-ui.card>
            @endif

            @include('matching.partials.assessment-report', ['report' => $report])

            <x-ui.card title="درباره {{ $profile->user->first_name }}">
                <dl class="grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
                    <div class="flex justify-between gap-3"><dt class="text-stone-500">محل زندگی</dt><dd class="font-semibold">{{ $profile->city?->name }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-stone-500">تحصیلات</dt><dd class="font-semibold">{{ $profile->education?->label() }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-stone-500">شغل</dt><dd class="font-semibold">{{ $profile->occupation }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-stone-500">قد</dt><dd class="font-semibold">{{ fa_num($profile->height_cm) }} سانتی‌متر</dd></div>
                    @foreach ($attributes as [$label, $value])
                        <div class="flex justify-between gap-3"><dt class="text-stone-500">{{ $label }}</dt><dd class="text-left font-semibold">{{ $value }}</dd></div>
                    @endforeach
                </dl>
                @if ($profile->bio)
                    <p class="mt-5 whitespace-pre-line border-t border-stone-100 pt-4 leading-8 text-stone-700">{{ $profile->bio }}</p>
                @endif
            </x-ui.card>

            @if ($answers !== [])
                <x-ui.card :title="$accepted ? 'از پرسشنامه (موارد عمومی و آنچه با شما به اشتراک گذاشته)' : 'از پرسشنامه'">
                    <dl class="space-y-3 text-sm">
                        @foreach ($answers as [$question, $answer])
                            <div class="flex flex-col gap-1 border-b border-stone-100 pb-3 last:border-0 sm:flex-row sm:justify-between sm:gap-6">
                                <dt class="text-stone-500">{{ $question }}</dt><dd class="font-semibold text-stone-800 sm:text-left">{{ $answer }}</dd>
                            </div>
                        @endforeach
                    </dl>
                </x-ui.card>
            @endif

            <p class="flex items-start gap-2 text-xs leading-6 text-stone-500"><x-ui.icon name="lock" class="mt-0.5 size-4 shrink-0"/>هم‌مانا نام خانوادگی، شماره تماس، تاریخ تولد و کد ملی اعضا را به هیچ عضوی نشان نمی‌دهد.</p>
        </div>
    </div>

    <x-ui.modal model="showReport" title="گزارش این پروفایل">
        <form id="report-form" wire:submit="report" class="space-y-4">
            <p class="text-sm leading-7 text-stone-600">گزارش شما محرمانه است و فقط کارشناسان هم‌مانا آن را می‌بینند.</p>
            <fieldset class="space-y-2">
                <legend class="sr-only">نوع گزارش</legend>
                @foreach ($categories as $c)
                    <label class="flex items-center gap-2.5 text-sm"><input type="radio" wire:model="category" value="{{ $c->value }}" class="size-4 border-stone-300 text-brand-700">{{ $c->label() }}</label>
                @endforeach
                @error('category')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
            </fieldset>
            <x-ui.textarea name="description" label="توضیح (اختیاری)" rows="3" maxlength="1000"/>
        </form>
        <x-slot:footer>
            <x-ui.button variant="secondary" size="sm" x-on:click="open = false">انصراف</x-ui.button>
            <x-ui.button type="submit" form="report-form" size="sm" variant="danger" target="report">ثبت گزارش</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>

    <x-ui.modal model="showSend" title="ارسال درخواست آشنایی به {{ $profile->user->first_name }}">
        <ul class="space-y-2 text-sm leading-7 text-stone-600">
            <li>• یک اعتبار معرفی از حساب شما کم می‌شود (اعتبار فعلی: {{ fa_num($intro['credits']) }}).</li>
            <li>• {{ $profile->user->first_name }} تا {{ fa_num((int) setting('introductions.expiry_days')) }} روز فرصت پاسخ دارد؛ اگر پاسخی نیاید یا خودتان لغو کنید، اعتبار برمی‌گردد.</li>
            <li>• اگر درخواست پذیرفته نشود، اعتبار {{ setting('introductions.refund_on_reject') ? 'برمی‌گردد' : 'برنمی‌گردد' }}.</li>
        </ul>
        <x-slot:footer>
            <x-ui.button variant="secondary" size="sm" x-on:click="open = false">انصراف</x-ui.button>
            <x-ui.button size="sm" variant="gold" icon="heart" wire:click="sendRequest" target="sendRequest">ارسال درخواست</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>

    <x-ui.modal model="showWithdraw" title="پایان دادن به آشنایی">
        <p class="text-sm leading-7 text-stone-600">آشنایی شما با {{ $profile->user->first_name }} پایان می‌یابد و به او اطلاع داده می‌شود. اعتبار مصرف‌شده برنمی‌گردد.</p>
        <x-slot:footer>
            <x-ui.button variant="secondary" size="sm" x-on:click="open = false">انصراف</x-ui.button>
            <x-ui.button size="sm" variant="danger" wire:click="withdrawRequest" target="withdrawRequest">پایان آشنایی</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>

    <x-ui.modal model="showBlock" title="مسدود کردن {{ $profile->user->first_name }}">
        <p class="text-sm leading-7 text-stone-600">پس از مسدود کردن، شما و این عضو دیگر یکدیگر را در فهرست‌ها و پروفایل‌ها نمی‌بینید و نمی‌توانید درخواست آشنایی بفرستید. این عضو از مسدود شدن باخبر نمی‌شود.</p>
        <x-slot:footer>
            <x-ui.button variant="secondary" size="sm" x-on:click="open = false">انصراف</x-ui.button>
            <x-ui.button size="sm" variant="danger" icon="ban" wire:click="block" target="block">مسدود کن</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>
</div>
