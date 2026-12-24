<x-layouts.public>
    @php
        $slogan = trim((string) setting('site.tagline'));
        $start = auth()->user()?->homeRoute() ?? route('register');
        $action = auth()->check() ? 'رفتن به پیشخوان' : 'ثبت‌نام رایگان';
    @endphp
    <section class="mx-auto grid max-w-6xl items-center gap-10 px-4 py-10 sm:px-6 lg:grid-cols-2 lg:gap-16 lg:py-20">
        <div class="min-w-0">
            <p class="mb-4 flex items-center gap-3 font-semibold text-brand-700">
                <span class="h-0.5 w-10 bg-gold-400"></span>هم‌مانا برای آشنایی با هدف ازدواج
            </p>
            <h1 class="text-4xl leading-normal font-black text-brand-950 [overflow-wrap:anywhere] sm:text-5xl sm:leading-normal">{{ $slogan !== '' ? $slogan : 'از شناخت خود تا انتخاب همسر' }}</h1>
            <p class="mt-5 text-lg leading-9 text-stone-700">
                از زندگی مشترک چه می‌خواهید؟ در هم‌مانا از ارزش‌ها و برنامه‌هایتان می‌گویید، با افرادی که به خواسته‌های شما نزدیک‌ترند آشنا می‌شوید و با رضایت دوطرفه گفت‌وگو را آغاز می‌کنید.
            </p>
            <div class="mt-7 flex flex-wrap items-center gap-5">
                <x-ui.button :href="$start" size="lg">{{ $action }}</x-ui.button>
                <a href="#features" class="font-semibold text-brand-700 hover:underline">امکانات هم‌مانا ↓</a>
            </div>
        </div>

        <div class="relative isolate overflow-hidden rounded-3xl bg-brand-900 p-6 text-white sm:p-10">
            <div aria-hidden="true" class="absolute -top-20 -left-20 -z-10 size-64 rounded-full border border-gold-200/30"></div>
            <div aria-hidden="true" class="absolute -top-12 -left-10 -z-10 size-64 rounded-full border border-brand-200/30"></div>
            <h2 class="text-2xl leading-relaxed font-bold text-gold-200">چرا دیدگاه مشترک در انتخاب همسر مهم است؟</h2>
            <p class="mt-4 leading-8">
                شاید هر دو بگویید «خانواده برایم مهم است». برای یکی، این جمله یعنی نزدیک پدر و مادر زندگی کردن و برای دیگری، یعنی وقت گذاشتن برای همسر و فرزندان. وقتی از زندگی روزمره حرف می‌زنید، معنای این شباهت‌ها روشن‌تر می‌شود.
            </p>
            <p class="mt-4 leading-8">
                برای ساختن آینده‌ای مشترک لازم نیست در همه‌چیز هم‌نظر باشید. مهم این است که بدانید در چه ارزش‌هایی هم‌سو هستید و وقتی درباره فرزندآوری، کار یا شیوه خرج کردن اختلاف دارید، چطور به تصمیمی می‌رسید که هر دو با آن راحت باشید.
            </p>
        </div>
    </section>

    <section id="features" class="scroll-mt-16 border-y border-stone-200 bg-white">
        <div class="mx-auto max-w-6xl px-4 py-12 sm:px-6 lg:py-16">
            <h2 class="text-2xl font-bold text-brand-950 sm:text-3xl">هم‌مانا چگونه به شناخت بهتر کمک می‌کند؟</h2>
            <div class="mt-10 grid gap-9 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ([
                    ['heart', 'خواسته‌هایتان را روشن کنید', 'پرسشنامه را به‌تدریج تکمیل کنید. از سبک زندگی و باورهای خود بگویید و جداگانه مشخص کنید از همسر آینده‌تان چه انتظاری دارید.'],
                    ['users', 'شباهت‌ها و تفاوت‌ها را ببینید', 'پاسخ‌های خود و طرف مقابل را مقایسه کنید. تفاوت در موضوعی مثل فرزندآوری می‌تواند نقطه شروع یک گفت‌وگوی مهم باشد.'],
                    ['shield', 'با هویت تأییدشده درخواست بدهید', 'پیش از ارسال درخواست آشنایی، اطلاعات هویتی و مالکیت شماره موبایل شما بررسی می‌شود. انتخاب اینکه به چه کسی درخواست بدهید با شماست.'],
                    ['chat', 'با رضایت دوطرفه صحبت کنید', 'وقتی درخواست آشنایی پذیرفته شد، می‌توانید در هم‌مانا پیام بدهید. شماره تماس شما به‌طور خودکار در اختیار طرف مقابل قرار نمی‌گیرد.'],
                    ['eye-off', 'خانواده را به انتخاب خود همراه کنید', 'اگر به یکی از اعضای خانواده دسترسی بدهید، می‌تواند خلاصه‌ای محدود از پروفایل کسی را ببیند که برایتان درخواست آشنایی فرستاده است.'],
                    ['academic-cap', 'از مشاور کمک بگیرید', 'مشاوران را بر اساس تخصص و محل فعالیت بررسی کنید. از میان زمان‌های آزاد و روش‌های ارائه‌شده، برای جلسه حضوری یا آنلاین درخواست نوبت بدهید.'],
                ] as [$icon, $title, $description])
                    <article>
                        <span class="grid size-11 place-items-center rounded-xl bg-brand-50 text-brand-700"><x-ui.icon :name="$icon" class="size-6"/></span>
                        <h3 class="mt-4 text-lg font-bold text-brand-900">{{ $title }}</h3>
                        <p class="mt-2 leading-8 text-stone-600">{{ $description }}</p>
                    </article>
                @endforeach
            </div>
        </div>
    </section>

    <section class="mx-auto max-w-3xl px-4 py-12 sm:px-6 lg:py-16">
        <h2 class="mb-5 text-2xl font-bold text-brand-950">پیش از شروع شاید بپرسید</h2>
        @foreach ([
            'چطور اولین پیشنهادها را ببینم؟' => 'با شماره موبایل ثبت‌نام کنید، اطلاعات پروفایلتان را تکمیل کنید و به پرسش‌های سازگاری پاسخ دهید. سپس در پیشخوان، پیشنهادهای آشنایی را بررسی کنید.',
            'امتیاز سازگاری چه معنایی دارد؟' => 'این امتیاز نشان می‌دهد پاسخ‌ها و انتظارات شما تا چه اندازه با هم هماهنگ‌اند. هیچ امتیازی موفقیت ازدواج را تضمین نمی‌کند. درباره موضوعاتی که برایتان مهم است بیشتر گفت‌وگو کنید.',
            'چه زمانی از اعتبار آشنایی من کم می‌شود؟' => 'دیدن پیشنهادها اعتباری مصرف نمی‌کند. با ارسال درخواست، یک اعتبار از فرستنده و با پذیرش آن، یک اعتبار از پذیرنده کم می‌شود. اگر درخواست در انتظار پاسخ را لغو کنید یا زمان آن تمام شود، اعتبارتان برمی‌گردد.',
            'دعوت از دوستان چگونه به حساب می‌آید؟' => 'پس از احراز هویت می‌توانید دوستانتان را دعوت کنید. هر دعوت زمانی به حساب می‌آید که دوستتان از طریق دعوت شما عضو شود، پروفایلش را تکمیل کند و احراز هویت شود. شرایط پاداش را در صفحه دعوت از دوستان ببینید.',
        ] as $question => $answer)
            <details class="group border-b border-stone-200">
                <summary class="flex cursor-pointer list-none items-center justify-between gap-4 py-5 font-semibold text-brand-800">
                    {{ $question }}<span aria-hidden="true" class="text-2xl group-open:rotate-45">+</span>
                </summary>
                <p class="pb-5 leading-8 text-stone-700">{{ $answer }}</p>
            </details>
        @endforeach
    </section>
    <section class="mx-auto max-w-6xl px-4 sm:px-6">
        <div class="rounded-3xl bg-brand-900 px-6 py-10 text-center text-white">
            <h2 class="text-2xl leading-relaxed font-bold">از آنچه برایتان مهم است شروع کنید</h2>
            <p class="mt-2 leading-8 text-brand-100">برای تکمیل پروفایل و پاسخ به پرسش‌ها به خودتان فرصت بدهید.</p>
            <x-ui.button :href="$start" variant="gold" size="lg" class="mt-6">{{ $action }}</x-ui.button>
        </div>
    </section>
</x-layouts.public>
