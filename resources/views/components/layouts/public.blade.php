@props(['title' => null])
<x-layouts.base :title="$title">
    <header class="sticky top-0 z-30 border-b border-stone-200/60 bg-sand-50/85 backdrop-blur">
        <div class="mx-auto flex h-16 max-w-6xl items-center justify-between px-4 sm:px-6">
            <a href="{{ route('home') }}" aria-label="هم‌مانا، صفحه نخست"><x-ui.logo/></a>
            <nav class="flex items-center gap-2">
                @auth
                    <x-ui.button :href="auth()->user()->homeRoute()" size="sm" icon="home">پیشخوان</x-ui.button>
                @else
                    <x-ui.button :href="route('login')" variant="ghost" size="sm">ورود</x-ui.button>
                    <x-ui.button :href="route('register')" size="sm">ثبت‌نام</x-ui.button>
                @endauth
            </nav>
        </div>
    </header>

    <main id="main">{{ $slot }}</main>

    <footer class="mt-16 border-t border-stone-200 bg-white">
        <div class="mx-auto flex max-w-6xl flex-col gap-6 px-4 py-10 sm:flex-row sm:items-center sm:justify-between sm:px-6">
            <div class="space-y-2">
                <x-ui.logo size="sm"/>
                <p class="text-sm text-stone-500">{{ setting('site.tagline') }}</p>
            </div>
            <nav class="flex flex-wrap gap-x-6 gap-y-2 text-sm text-stone-600">
                <a class="hover:text-brand-700" href="{{ route('legal.terms') }}">قوانین و مقررات</a>
                <a class="hover:text-brand-700" href="{{ route('legal.privacy') }}">حریم خصوصی</a>
                <span>پشتیبانی: <span dir="ltr">{{ fa_num(config('zaryab.support_phone')) }}</span> ({{ setting('site.support_hours') }})</span>
            </nav>
        </div>
    </footer>
</x-layouts.base>
