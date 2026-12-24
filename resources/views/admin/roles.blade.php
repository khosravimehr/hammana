<x-layouts.admin title="نقش‌ها و دسترسی‌ها">
    <x-ui.page-header title="نقش‌ها و دسترسی‌ها" description="دسترسی هر نقش. مدیر ارشد به همه بخش‌ها دسترسی دارد. فهرست دسترسی‌ها در پیکربندی سامانه تعریف می‌شود."/>

    <x-ui.card padding="p-0">
        <div class="overflow-x-auto">
            <table class="w-full min-w-[56rem] text-sm">
                <thead class="sticky top-0 bg-stone-50 text-xs text-stone-600">
                    <tr>
                        <th scope="col" class="px-5 py-3 text-right font-semibold">دسترسی</th>
                        @foreach ($roleLabels as $key => $label)
                            <th scope="col" class="px-3 py-3 text-center font-semibold">
                                {{ $label }}
                                <span class="block font-normal text-stone-400">{{ fa_num($roles[$key]->users_count ?? 0) }} کاربر</span>
                            </th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($groups as $group => $permissions)
                        <tr class="bg-sand-100/60"><th colspan="{{ count($roleLabels) + 1 }}" scope="colgroup" class="px-5 py-2 text-right text-xs font-bold text-stone-700">{{ $group }}</th></tr>
                        @foreach ($permissions as $permission => $label)
                            <tr class="border-b border-stone-100">
                                <td class="px-5 py-2.5 text-stone-700">{{ $label }} <span dir="ltr" class="block text-xs text-stone-400">{{ $permission }}</span></td>
                                @foreach ($roleLabels as $key => $roleLabel)
                                    @php $has = $key === 'super_admin' || (isset($roles[$key]) && $roles[$key]->permissions->contains('name', $permission)); @endphp
                                    <td class="px-3 py-2.5 text-center">
                                        @if ($has)
                                            <x-ui.icon name="check" class="mx-auto size-5 text-brand-600"/><span class="sr-only">دارد</span>
                                        @else
                                            <span class="text-stone-300" aria-hidden="true">—</span><span class="sr-only">ندارد</span>
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    @endforeach
                </tbody>
            </table>
        </div>
    </x-ui.card>
</x-layouts.admin>
