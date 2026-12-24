<div>
    <x-ui.page-header title="اعضا و کاربران" description="جست‌وجو با شماره موبایل کامل، نام یا شناسه."/>

    <x-ui.card padding="p-0">
        <div class="grid gap-3 border-b border-stone-100 p-4 sm:grid-cols-[minmax(0,1fr)_12rem_10rem]">
            <div class="relative">
                <label for="user-search" class="sr-only">جست‌وجو</label>
                <x-ui.icon name="search" class="pointer-events-none absolute top-1/2 right-3 size-5 -translate-y-1/2 text-stone-400"/>
                <input id="user-search" type="search" wire:model.live.debounce.400ms="search" class="field ps-10" placeholder="۰۹۱۲… یا نام یا شناسه">
            </div>
            <div>
                <label for="user-role" class="sr-only">نقش</label>
                <select id="user-role" wire:model.live="role" class="field">
                    <option value="">همه نقش‌ها</option>
                    @foreach ($roles as $key => $label)
                        <option value="{{ $key }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="user-status" class="sr-only">وضعیت</label>
                <select id="user-status" wire:model.live="status" class="field">
                    <option value="">همه وضعیت‌ها</option>
                    @foreach ($statuses as $s)
                        <option value="{{ $s->value }}">{{ $s->label() }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        <div wire:loading.class="opacity-60" class="overflow-x-auto transition">
            @if ($users->isEmpty())
                <x-ui.empty icon="search" title="کاربری پیدا نشد" text="عبارت جست‌وجو یا فیلترها را تغییر دهید."/>
            @else
                <table class="w-full min-w-[44rem] text-sm">
                    <thead class="bg-stone-50 text-right text-xs text-stone-500">
                        <tr>
                            <th scope="col" class="px-5 py-2.5 font-semibold">نام</th>
                            <th scope="col" class="px-5 py-2.5 font-semibold">موبایل</th>
                            <th scope="col" class="px-5 py-2.5 font-semibold">نقش</th>
                            <th scope="col" class="px-5 py-2.5 font-semibold">وضعیت</th>
                            <th scope="col" class="px-5 py-2.5 font-semibold">ثبت‌نام</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-stone-100">
                        @foreach ($users as $user)
                            <tr class="hover:bg-stone-50">
                                <td class="px-5 py-3"><a href="{{ route('admin.users.show', $user) }}" class="font-semibold text-brand-800 hover:underline">{{ $user->fullName() }}</a></td>
                                <td class="px-5 py-3 text-stone-600" dir="ltr">{{ mask_mobile($user->mobile) }}</td>
                                <td class="px-5 py-3 text-stone-600">{{ $user->roles->map(fn ($r) => $roles[$r->name] ?? $r->name)->join('، ') }}</td>
                                <td class="px-5 py-3"><x-ui.badge :tone="$user->status->tone()">{{ $user->status->label() }}</x-ui.badge></td>
                                <td class="px-5 py-3 whitespace-nowrap text-stone-500">{{ fa_date($user->created_at) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>

        @if ($users->hasPages())
            <div class="border-t border-stone-100 px-5 py-3">{{ $users->links() }}</div>
        @endif
    </x-ui.card>
</div>
