@props(['title' => null])
@php
    $user = auth()->user();
    $member = $user->isMember();
    // Main sections (top bar on desktop).
    $centerMember = $user->hasRole('center_manager') ? app(\App\Modules\Counseling\Services\CenterAccess::class)->membership($user) : null;
    $centerApproved = $centerMember && in_array($centerMember->center->status->value, ['approved', 'suspended'], true);
    $centerManages = (bool) $centerMember?->role->managesCenter();
    $counselor = $user->hasRole('counselor') || $centerManages;
    $family = $user->hasRole('family');
    $unreadMessages = $member ? app(\App\Modules\Messaging\Services\MessagingService::class)->unreadCount($user) : 0;
    // Main sections (top bar on desktop).
    $nav = [
        ['route' => 'dashboard', 'match' => 'dashboard', 'label' => 'پیشخوان', 'icon' => 'home', 'show' => $member],
        ['route' => 'discover', 'match' => 'discover|members.show', 'label' => 'آشنایی با اعضا', 'icon' => 'search', 'show' => $member],
        ['route' => 'questionnaires.index', 'match' => 'questionnaires.*', 'label' => 'پرسشنامه‌های من', 'icon' => 'document', 'show' => $member, 'badge' => $member ? app(\App\Modules\Questionnaires\Services\MemberQuestionnaires::class)->newCount($user) : 0],
        ['route' => 'requests', 'match' => 'requests', 'label' => 'درخواست‌ها', 'icon' => 'heart', 'show' => $member, 'badge' => $member ? \App\Modules\Introductions\Models\IntroductionRequest::where(['recipient_id' => $user->id, 'status' => 'pending'])->count() : 0],
        ['route' => 'messages.index', 'match' => 'messages.*', 'label' => 'گفت‌وگوها', 'icon' => 'chat', 'show' => $member, 'badge' => $unreadMessages],
        ['route' => 'profile.edit', 'match' => 'profile.edit', 'label' => 'پروفایل من', 'icon' => 'user', 'show' => $member],
        ['route' => 'center.dashboard', 'match' => 'center.dashboard', 'label' => 'پیشخوان مرکز', 'icon' => 'home', 'show' => (bool) $centerMember],
        ['route' => 'center.application', 'match' => 'center.application', 'label' => $centerApproved ? 'پروفایل مرکز' : 'درخواست عضویت', 'icon' => 'id-card', 'show' => $centerManages],
        ['route' => 'center.counselors', 'match' => 'center.counselors*', 'label' => 'مشاوران', 'icon' => 'users', 'show' => $centerApproved || $centerManages],
        ['route' => 'center.appointments', 'match' => 'center.appointments|center.holidays', 'label' => 'نوبت‌ها', 'icon' => 'clock', 'show' => $centerApproved, 'badge' => $centerApproved ? \App\Modules\Counseling\Models\CounselingAppointment::where(['counseling_center_id' => $centerMember->counseling_center_id, 'status' => 'pending'])->count() : 0],
        ['route' => 'counselor.index', 'match' => 'counselor.*', 'label' => 'پرونده‌های مشاوره', 'icon' => 'document', 'show' => $counselor],
        ['route' => 'family.index', 'match' => 'family.index', 'label' => 'همراهی خانواده', 'icon' => 'users', 'show' => $family],
    ];
    // Account items (user menu on desktop).
    $account = [
        ['route' => 'favorites', 'match' => 'favorites', 'label' => 'علاقه‌مندی‌ها', 'icon' => 'heart', 'show' => $member],
        ['route' => 'membership', 'match' => 'membership', 'label' => 'عضویت', 'icon' => 'shield', 'show' => $member],
        ['route' => 'credits', 'match' => 'credits', 'label' => 'اعتبار معرفی', 'icon' => 'sparkles', 'show' => $member],
        ['route' => 'wallet', 'match' => 'wallet', 'label' => 'کیف پول', 'icon' => 'key', 'show' => $member],
        ['route' => 'referrals', 'match' => 'referrals', 'label' => 'دعوت از دوستان', 'icon' => 'users', 'show' => $member],
        ['route' => 'counseling', 'match' => 'counseling|counseling.center|counseling.counselor|counseling.appointments', 'label' => 'مشاوره', 'icon' => 'chat', 'show' => $member],
        ['route' => 'center.team', 'match' => 'center.team', 'label' => 'کاربران مرکز', 'icon' => 'users', 'show' => (bool) $centerMember?->role->managesTeam()],
        ['route' => 'family.access', 'match' => 'family.access', 'label' => 'همراهی خانواده', 'icon' => 'users', 'show' => $member],
        ['route' => 'identity', 'match' => 'identity', 'label' => 'احراز هویت', 'icon' => 'id-card', 'show' => $member],
        ['route' => 'account.security', 'match' => 'account.security', 'label' => 'امنیت حساب', 'icon' => 'lock', 'show' => true],
        ['route' => 'admin.dashboard', 'match' => 'admin.*', 'label' => 'پنل مدیریت', 'icon' => 'sliders', 'show' => $user->can('admin.access')],
    ];
    $unreadNotifications = $user->unreadNotifications()->count();
    $is = fn ($item) => request()->routeIs(...explode('|', $item['match']));
@endphp
<x-layouts.base :title="$title">
    <div x-data="{ menu: false }">
        <header class="sticky top-0 z-30 border-b border-stone-200/70 bg-white/90 backdrop-blur">
            <div class="mx-auto flex h-16 max-w-6xl items-center justify-between gap-4 px-4 sm:px-6">
                <div class="flex items-center gap-3 xl:gap-6">
                    <a href="{{ $user->homeRoute() }}" aria-label="پیشخوان"><x-ui.logo size="sm"/></a>
                    <nav class="hidden items-center gap-0.5 lg:flex" aria-label="منوی اصلی">
                        @foreach ($nav as $item)
                            @continue(! $item['show'])
                            <a href="{{ route($item['route']) }}" @class([
                                'flex items-center gap-1.5 whitespace-nowrap rounded-lg px-2 py-2 text-sm font-semibold transition xl:gap-2 xl:px-3',
                                'bg-brand-50 text-brand-800' => $is($item),
                                'text-stone-600 hover:bg-stone-100 hover:text-stone-900' => ! $is($item),
                            ]) @if ($is($item)) aria-current="page" @endif>
                                <x-ui.icon :name="$item['icon']" class="size-[1.15rem]"/>{{ $item['label'] }}
                                @if (! empty($item['badge']))<span class="rounded-full bg-gold-400 px-1.5 text-xs text-stone-900">{{ fa_num($item['badge']) }}</span>@endif
                            </a>
                        @endforeach
                    </nav>
                </div>

                <div class="flex items-center gap-1">
                <a href="{{ route('notifications') }}" class="relative rounded-lg p-2 text-stone-600 hover:bg-stone-100" aria-label="اعلان‌ها">
                    <x-ui.icon name="bell" class="size-6"/>
                    @if ($unreadNotifications)<span class="absolute -top-0.5 -left-0.5 grid min-w-5 place-items-center rounded-full bg-gold-400 px-1 text-[11px] font-bold text-stone-900">{{ fa_num($unreadNotifications) }}</span>@endif
                </a>
                {{-- User menu (desktop) --}}
                <div class="relative hidden lg:block" x-data="{ open: false }" x-on:click.outside="open = false" x-on:keydown.escape.window="open = false">
                    <button type="button" x-on:click="open = ! open" :aria-expanded="open" aria-haspopup="menu" id="user-menu-button"
                        class="flex items-center gap-2 rounded-lg px-3 py-2 text-sm font-semibold text-stone-700 hover:bg-stone-100">
                        <span class="grid size-8 place-items-center rounded-full bg-brand-700 text-sm text-white">{{ mb_substr($user->first_name, 0, 1) }}</span>
                        {{ $user->first_name }}
                        <x-ui.icon name="chevron-left" class="size-4 -rotate-90"/>
                    </button>
                    <div x-show="open" x-cloak x-transition.origin.top.left role="menu" aria-labelledby="user-menu-button"
                        class="absolute left-0 top-full mt-2 max-h-[calc(100dvh-5rem)] w-56 overflow-y-auto overscroll-contain rounded-xl border border-stone-200 bg-white p-1.5 shadow-(--shadow-raised)">
                        <p class="truncate px-3 py-2 text-xs text-stone-500">{{ $user->fullName() }}</p>
                        @foreach ($account as $item)
                            @continue(! $item['show'])
                            <a href="{{ route($item['route']) }}" role="menuitem" class="flex items-center gap-2.5 rounded-lg px-3 py-2 text-sm font-semibold {{ $is($item) ? 'bg-brand-50 text-brand-800' : 'text-stone-700 hover:bg-stone-100' }}">
                                <x-ui.icon :name="$item['icon']" class="size-[1.15rem]"/>{{ $item['label'] }}
                                @if (! empty($item['badge']))<span class="rounded-full bg-gold-400 px-1.5 text-xs text-stone-900">{{ fa_num($item['badge']) }}</span>@endif
                            </a>
                        @endforeach
                        <form method="POST" action="{{ route('logout') }}" class="mt-1 border-t border-stone-100 pt-1">
                            @csrf
                            <button type="submit" role="menuitem" class="flex w-full items-center gap-2.5 rounded-lg px-3 py-2 text-sm font-semibold text-red-600 hover:bg-red-50"><x-ui.icon name="logout" class="size-[1.15rem]"/>خروج</button>
                        </form>
                    </div>
                </div>

                <button type="button" class="rounded-lg p-2 text-stone-600 hover:bg-stone-100 lg:hidden" x-on:click="menu = ! menu" :aria-expanded="menu" aria-label="منو">
                    <x-ui.icon name="menu" class="size-6"/>
                </button>
                </div>
            </div>

            {{-- Mobile menu. It sits inside the sticky header, so it is limited to the screen below
                 the bar and scrolls on its own: the last items (and «خروج») stay reachable on short
                 and landscape screens. --}}
            <nav x-show="menu" x-cloak x-transition class="max-h-[calc(100dvh-4rem)] overflow-y-auto overscroll-contain border-t border-stone-100 bg-white px-4 py-3 lg:hidden" aria-label="منوی موبایل">
                <p class="px-3 pb-2 text-sm text-stone-500">{{ $user->fullName() }}</p>
                @foreach ([...$nav, ...$account] as $item)
                    @continue(! $item['show'])
                    <a href="{{ route($item['route']) }}" class="flex items-center gap-3 rounded-lg px-3 py-2.5 font-semibold {{ $is($item) ? 'bg-brand-50 text-brand-800' : 'text-stone-700' }}">
                        <x-ui.icon :name="$item['icon']"/>{{ $item['label'] }}
                        @if (! empty($item['badge']))<span class="rounded-full bg-gold-400 px-1.5 text-xs text-stone-900">{{ fa_num($item['badge']) }}</span>@endif
                    </a>
                @endforeach
                <form method="POST" action="{{ route('logout') }}" class="mt-1 border-t border-stone-100 pt-2">
                    @csrf
                    <button type="submit" class="flex w-full items-center gap-3 rounded-lg px-3 py-2.5 font-semibold text-red-600"><x-ui.icon name="logout"/>خروج</button>
                </form>
            </nav>
        </header>

        <main id="main" class="mx-auto max-w-6xl px-4 py-8 sm:px-6">
            <x-ui.flash class="mb-6"/>
            {{ $slot }}
        </main>
    </div>
</x-layouts.base>
