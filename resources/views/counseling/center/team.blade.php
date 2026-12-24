<div>
    <x-ui.page-header title="کاربران مرکز" description="هر کاربر با شماره موبایل خودش وارد می‌شود. کارمند پذیرش فقط نوبت‌ها و برنامه کاری را می‌بیند و به مدارک و پرونده‌ها دسترسی ندارد."/>
    <x-ui.flash class="mb-6"/>
    @error('team')<x-ui.alert tone="danger" class="mb-4">{{ $message }}</x-ui.alert>@enderror
    <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_22rem]">
        <x-ui.card padding="p-0">
            @foreach ($members as $m)
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-stone-100 px-5 py-3 last:border-0" wire:key="tm-{{ $m->id }}">
                    <div>
                        <p class="font-semibold text-stone-900">{{ $m->user->fullName() }}</p>
                        <p class="text-sm text-stone-500" dir="ltr">{{ mask_mobile($m->user->mobile) }}</p>
                    </div>
                    <div class="flex items-center gap-3">
                        <x-ui.badge tone="brand">{{ $m->role->label() }}</x-ui.badge>
                        @if ($m->role->value !== 'owner' && $m->user_id !== auth()->id())
                            <button type="button" wire:click="remove({{ $m->id }})" wire:confirm="دسترسی این کاربر به مرکز برداشته شود؟" class="text-sm font-semibold text-red-700 hover:underline">حذف</button>
                        @endif
                    </div>
                </div>
            @endforeach
        </x-ui.card>
        <x-ui.card title="افزودن کاربر">
            <form wire:submit="add" class="space-y-4" novalidate>
                <x-ui.input name="first_name" label="نام"/>
                <x-ui.input name="last_name" label="نام خانوادگی"/>
                <x-ui.input name="mobile" label="موبایل" ltr inputmode="tel"/>
                <x-ui.select name="role" label="نقش" :options="$roles" :placeholder="null"/>
                <p class="text-xs leading-6 text-stone-500">رمزی ساخته یا نمایش داده نمی‌شود؛ کاربر با پیامک و «فراموشی رمز» رمز خود را تعیین می‌کند.</p>
                <x-ui.button type="submit" block target="add">افزودن</x-ui.button>
            </form>
        </x-ui.card>
    </div>
</div>
