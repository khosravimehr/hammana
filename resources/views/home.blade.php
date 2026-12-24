<x-layouts.public>
    {{-- Hero --}}
    <section class="relative overflow-hidden">
        <div aria-hidden="true" class="pointer-events-none absolute -top-40 -left-32 size-[34rem] rounded-full border-[4rem] border-gold-300/15"></div>
        <div aria-hidden="true" class="pointer-events-none absolute -top-16 left-40 hidden size-[22rem] rounded-full border-[3rem] border-brand-300/15 md:block"></div>

        <div class="relative mx-auto grid max-w-6xl items-center gap-12 px-4 pt-14 pb-20 sm:px-6 lg:grid-cols-[1.1fr_0.9fr] lg:pt-20">
            <div>
                <p class="inline-flex items-center gap-2 rounded-full bg-gold-100 px-3 py-1 text-sm font-semibold text-gold-800"><x-ui.icon name="shield" class="size-4"/>اعضای احرازهویت‌شده، گفت‌وگوی محرمانه</p>
                <h1 class="mt-5 text-4xl leading-[1.45] font-extrabold text-stone-900 sm:text-5xl sm:leading-[1.4]">
                    آشنایی محترمانه،<br><span class="text-brand-700">با نیت ازدواج.</span>
                </h1>
                <p class="mt-5 max-w-xl text-lg leading-9 text-stone-600">
                    هم‌مانا به شما کمک می‌کند همراهی هم‌سو برای زندگی مشترک پیدا کنید؛ با پرسشنامه سازگاری، درخواست آشنایی کنترل‌شده و حفظ کامل حریم خصوصی.
                </p>
                <div class="mt-8 flex flex-wrap gap-3">
                    <x-ui.button :href="route('register')" size="lg">ثبت‌نام رایگان</x-ui.button>
                    <x-ui.button :href="route('login')" variant="secondary" size="lg">ورود به حساب</x-ui.button>
                </div>
            </div>

            <div class="card relative p-6 sm:p-8">
                <p class="text-sm font-bold text-gold-700">چرا هم‌مانا؟</p>
                <ul class="mt-5 space-y-5">
                    @foreach ([
                        ['shield', 'هویت واقعی', 'پیش از ارسال هر درخواست آشنایی، هویت و مالکیت شماره موبایل عضو استعلام می‌شود.'],
                        ['eye-off', 'حریم خصوصی', 'شماره تماس، کد ملی و اطلاعات هویتی شما به هیچ عضوی نمایش داده نمی‌شود.'],
                        ['heart', 'آشنایی دوطرفه', 'گفت‌وگو فقط وقتی آغاز می‌شود که هر دو طرف درخواست را پذیرفته باشند.'],
                        ['users', 'همراهی مشاور', 'در صورت تمایل، با رضایت شما، مرکز مشاوره معتبر در کنار شماست.'],
                    ] as [$icon, $title, $text])
                        <li class="flex gap-4">
                            <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-brand-50 text-brand-700"><x-ui.icon :name="$icon" class="size-6"/></span>
                            <div>
                                <p class="font-bold text-stone-900">{{ $title }}</p>
                                <p class="mt-1 text-sm leading-7 text-stone-600">{{ $text }}</p>
                            </div>
                        </li>
                    @endforeach
                </ul>
            </div>
        </div>
    </section>

    {{-- How it works --}}
    <section class="border-y border-stone-200/70 bg-white">
        <div class="mx-auto max-w-6xl px-4 py-16 sm:px-6">
            <h2 class="text-center text-2xl font-extrabold text-stone-900 sm:text-3xl">هم‌مانا چگونه کار می‌کند؟</h2>
            <ol class="mt-10 grid gap-6 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ([
                    ['ثبت‌نام', 'با شماره موبایل ثبت‌نام کنید؛ تکمیل پروفایل را با فرصت انجام دهید.'],
                    ['پرسشنامه', 'به پرسش‌های سازگاری پاسخ دهید تا پیشنهادهای هم‌سوتری ببینید.'],
                    ['درخواست آشنایی', 'پس از احراز هویت، برای عضو مورد نظر درخواست آشنایی بفرستید.'],
                    ['گفت‌وگو', 'با پذیرش دوطرفه، گفت‌وگوی امن و محرمانه آغاز می‌شود.'],
                ] as $i => [$title, $text])
                    <li class="rounded-(--radius-card) bg-sand-50 p-6">
                        <span class="grid size-10 place-items-center rounded-full bg-gold-400 font-extrabold text-stone-900">{{ fa_num($i + 1) }}</span>
                        <p class="mt-4 font-bold text-stone-900">{{ $title }}</p>
                        <p class="mt-2 text-sm leading-7 text-stone-600">{{ $text }}</p>
                    </li>
                @endforeach
            </ol>
        </div>
    </section>

    {{-- Closing CTA --}}
    <section class="mx-auto max-w-6xl px-4 pt-16 sm:px-6">
        <div class="relative overflow-hidden rounded-(--radius-card) bg-brand-900 px-6 py-12 text-center text-white sm:px-12">
            <div aria-hidden="true" class="pointer-events-none absolute -right-20 -bottom-24 size-72 rounded-full border-[2.5rem] border-gold-400/15"></div>
            <h2 class="relative text-2xl font-extrabold sm:text-3xl">آغاز یک آشنایی جدی و محترمانه</h2>
            <p class="relative mx-auto mt-3 max-w-xl leading-8 text-brand-100">ثبت‌نام رایگان است و تکمیل پروفایل را هر وقت آماده بودید انجام می‌دهید.</p>
            <x-ui.button :href="route('register')" variant="gold" size="lg" class="relative mt-7">همین حالا ثبت‌نام کنید</x-ui.button>
        </div>
    </section>
</x-layouts.public>
