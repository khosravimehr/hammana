@props(['title' => null])
<x-layouts.base :title="$title">
    <div class="grid min-h-screen lg:grid-cols-[minmax(0,1fr)_minmax(0,1.1fr)]">
        {{-- Brand panel (desktop) --}}
        <aside class="relative hidden overflow-hidden bg-brand-900 text-white lg:flex lg:flex-col lg:justify-between lg:p-12">
            <div aria-hidden="true" class="pointer-events-none absolute -left-24 -bottom-24 size-[28rem] rounded-full border-[3rem] border-gold-400/10"></div>
            <div aria-hidden="true" class="pointer-events-none absolute -left-4 bottom-24 size-[20rem] rounded-full border-[2.5rem] border-brand-300/10"></div>
            <a href="{{ route('home') }}" class="relative"><x-ui.logo inverse size="lg"/></a>
            <div class="relative max-w-md space-y-6">
                <p class="text-3xl leading-[1.6] font-extrabold">آشنایی محترمانه،<br><span class="text-gold-300">با نیت ازدواج.</span></p>
                <ul class="space-y-4 text-brand-100">
                    <li class="flex gap-3"><x-ui.icon name="shield" class="size-6 shrink-0 text-gold-300"/>هویت اعضا پیش از هر درخواست آشنایی استعلام می‌شود.</li>
                    <li class="flex gap-3"><x-ui.icon name="eye-off" class="size-6 shrink-0 text-gold-300"/>شماره تماس و اطلاعات هویتی شما به هیچ عضوی نمایش داده نمی‌شود.</li>
                    <li class="flex gap-3"><x-ui.icon name="heart" class="size-6 shrink-0 text-gold-300"/>گفت‌وگو فقط پس از پذیرش دوطرفه آغاز می‌شود.</li>
                </ul>
            </div>
            <p class="relative text-sm text-brand-200/80">© {{ fa_num(\App\Support\Iran\Jalali::format(now(), 'Y')) }} هم‌مانا</p>
        </aside>

        {{-- Form side --}}
        <div class="flex flex-col">
            <header class="flex items-center justify-between px-4 py-4 sm:px-8 lg:hidden">
                <a href="{{ route('home') }}"><x-ui.logo size="sm"/></a>
            </header>
            <main id="main" class="flex flex-1 items-start justify-center px-4 pb-12 sm:items-center sm:px-8">
                <div class="w-full max-w-md py-6">
                    {{ $slot }}
                </div>
            </main>
            <footer class="flex flex-wrap justify-center gap-x-5 gap-y-1 px-4 pb-6 text-xs text-stone-500">
                <a class="hover:text-brand-700" href="{{ route('legal.terms') }}">قوانین و مقررات</a>
                <a class="hover:text-brand-700" href="{{ route('legal.privacy') }}">حریم خصوصی</a>
            </footer>
        </div>
    </div>
</x-layouts.base>
