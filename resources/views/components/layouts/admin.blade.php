@props(['title' => null])
@php
    $user = auth()->user();
    $sections = [
        'عمومی' => [
            ['route' => 'admin.dashboard', 'match' => 'admin.dashboard', 'label' => 'داشبورد', 'icon' => 'chart', 'can' => 'admin.access'],
        ],
        'کاربران' => [
            ['route' => 'admin.users.index', 'match' => 'admin.users.*', 'label' => 'اعضا و کاربران', 'icon' => 'users', 'can' => 'members.view'],
            ['route' => 'admin.photos', 'match' => 'admin.photos', 'label' => 'بررسی عکس‌ها', 'icon' => 'camera', 'can' => 'photos.moderate'],
            ['route' => 'admin.identity', 'match' => 'admin.identity', 'label' => 'احراز هویت', 'icon' => 'id-card', 'can' => 'identity.view'],
            ['route' => 'admin.roles', 'match' => 'admin.roles', 'label' => 'نقش‌ها و دسترسی‌ها', 'icon' => 'key', 'can' => 'roles.view'],
        ],
        'تطبیق و نظارت' => [
            ['route' => 'admin.introductions', 'match' => 'admin.introductions', 'label' => 'درخواست‌های آشنایی', 'icon' => 'heart', 'can' => 'introductions.view'],
            ['route' => 'admin.questionnaires.index', 'match' => ['admin.questionnaires.*', 'admin.questionnaire-domains'], 'label' => 'پرسشنامه‌ها', 'icon' => 'document', 'can' => 'questionnaires.manage'],
            ['route' => 'admin.compatibility-reports', 'match' => 'admin.compatibility-reports', 'label' => 'گزارش هم‌خوانی', 'icon' => 'sparkles', 'can' => 'compatibility.reports'],
            ['route' => 'admin.matching-rules', 'match' => 'admin.matching-rules', 'label' => 'قواعد تطبیق', 'icon' => 'sparkles', 'can' => 'matching.manage'],
            ['route' => 'admin.counseling', 'match' => 'admin.counseling*', 'label' => 'مراکز مشاوره', 'icon' => 'users', 'can' => 'counseling.view'],
            ['route' => 'admin.reports', 'match' => 'admin.reports', 'label' => 'گزارش‌های تخلف', 'icon' => 'warning', 'can' => 'reports.view'],
        ],
        'مالی و عضویت' => [
            ['route' => 'admin.membership', 'match' => 'admin.membership', 'label' => 'عضویت و بسته', 'icon' => 'shield', 'can' => 'membership.manage'],
            ['route' => 'admin.payments', 'match' => 'admin.payments', 'label' => 'پرداخت‌ها و کیف پول', 'icon' => 'chart', 'can' => 'payments.view'],
            ['route' => 'admin.referrals', 'match' => 'admin.referrals', 'label' => 'معرفی دوستان', 'icon' => 'users', 'can' => 'referrals.view'],
        ],
        'سامانه' => [
            ['route' => 'admin.profile-attributes', 'match' => 'admin.profile-attributes', 'label' => 'فیلدهای پروفایل', 'icon' => 'document', 'can' => 'profile_attributes.manage'],
            ['route' => 'admin.notification-templates', 'match' => 'admin.notification-templates', 'label' => 'قالب‌های پیامک', 'icon' => 'bell', 'can' => 'notifications.manage'],
            ['route' => 'admin.legal', 'match' => 'admin.legal', 'label' => 'قوانین و حریم خصوصی', 'icon' => 'document', 'can' => 'legal.manage'],
            ['route' => 'admin.providers', 'match' => 'admin.providers', 'label' => 'سرویس‌دهنده‌ها', 'icon' => 'key', 'can' => 'providers.configure'],
            ['route' => 'admin.settings', 'match' => 'admin.settings', 'label' => 'تنظیمات', 'icon' => 'sliders', 'can' => 'settings.manage'],
            ['route' => 'admin.audit', 'match' => 'admin.audit', 'label' => 'گزارش رخدادها', 'icon' => 'document', 'can' => 'audit.view'],
        ],
    ];
@endphp
<x-layouts.base :title="$title" body-class="bg-stone-50 lg:overflow-hidden">
    {{-- Desktop: the menu and the main section scroll separately, each with its scrollbar on its
         right edge (RTL would put them on the left): the outer right bar scrolls the menu, the bar
         beside the menu scrolls the page. Scroll areas are LTR boxes around RTL content. --}}
    <div x-data="{ sidebar: false }" class="lg:grid lg:h-screen lg:grid-cols-[16rem_minmax(0,1fr)] lg:overflow-hidden">
        {{-- Sidebar (right side in RTL) --}}
        <div x-show="sidebar" x-cloak x-transition.opacity class="fixed inset-0 z-40 bg-stone-900/40 lg:hidden" x-on:click="sidebar = false"></div>
        <aside :class="sidebar ? 'translate-x-0' : 'invisible translate-x-full lg:visible lg:translate-x-0'"
            class="invisible fixed inset-y-0 right-0 z-50 flex w-64 translate-x-full flex-col lg:visible bg-brand-950 text-brand-100 transition-transform lg:sticky lg:top-0 lg:h-screen lg:translate-x-0">
            <div class="flex h-16 items-center justify-between px-5">
                <a href="{{ route('admin.dashboard') }}"><x-ui.logo inverse size="sm"/></a>
                <span class="rounded-md bg-gold-400/15 px-2 py-0.5 text-xs font-semibold text-gold-300">مدیریت</span>
            </div>
            <nav class="flex-1 overflow-y-auto [direction:ltr]" aria-label="منوی مدیریت">
                <div class="space-y-6 px-3 py-4 [direction:rtl]">
                @foreach ($sections as $heading => $items)
                    @php $visible = array_filter($items, fn ($i) => $user->can($i['can'])); @endphp
                    @continue(empty($visible))
                    <div>
                        <p class="px-3 pb-2 text-xs font-semibold text-brand-300/70">{{ $heading }}</p>
                        @foreach ($visible as $item)
                            @php $active = request()->routeIs($item['match']); @endphp
                            <a href="{{ route($item['route']) }}" @class([
                                'flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-semibold transition',
                                'bg-white/10 text-white' => $active,
                                'text-brand-100/80 hover:bg-white/5 hover:text-white' => ! $active,
                            ]) @if ($active) aria-current="page" @endif>
                                <x-ui.icon :name="$item['icon']" class="size-5"/>{{ $item['label'] }}
                            </a>
                        @endforeach
                    </div>
                @endforeach
                </div>
            </nav>
            <div class="border-t border-white/10 p-3">
                <a href="{{ route('account.security') }}" class="flex items-center gap-3 rounded-lg px-3 py-2 text-sm text-brand-100/80 hover:bg-white/5 hover:text-white"><x-ui.icon name="lock" class="size-5"/>امنیت حساب</a>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="flex w-full items-center gap-3 rounded-lg px-3 py-2 text-sm text-brand-100/80 hover:bg-white/5 hover:text-white"><x-ui.icon name="logout" class="size-5"/>خروج</button>
                </form>
            </div>
        </aside>

        <div id="admin-scroll" class="min-w-0 lg:h-screen lg:overflow-y-auto lg:[direction:ltr]">
          <div class="[direction:rtl]">
            <header class="sticky top-0 z-30 flex h-16 items-center justify-between gap-3 border-b border-stone-200 bg-white/90 px-4 backdrop-blur sm:px-6">
                <div class="flex items-center gap-3">
                    <button type="button" class="rounded-lg p-2 text-stone-600 hover:bg-stone-100 lg:hidden" x-on:click="sidebar = true" aria-label="منو"><x-ui.icon name="menu" class="size-6"/></button>
                    <p class="font-bold text-stone-800">{{ $title }}</p>
                </div>
                <div class="text-sm text-stone-600">
                    {{ $user->fullName() }}
                    <span class="text-stone-400">·</span>
                    <span class="text-stone-500">{{ $user->getRoleNames()->map(fn ($r) => config("zaryab-permissions.roles.$r", $r))->join('، ') }}</span>
                </div>
            </header>
            <main id="main" class="px-4 py-6 sm:px-6 lg:px-8">
                <x-ui.flash class="mb-6"/>
                {{ $slot }}
            </main>
          </div>
        </div>
    </div>
</x-layouts.base>
