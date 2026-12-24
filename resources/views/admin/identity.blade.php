<div>
    <x-ui.page-header title="احراز هویت" description="وضعیت استعلام‌های هویتی اعضا. اطلاعات هویتی برگشتی از سرویس‌ها ذخیره نمی‌شود؛ فقط نتیجه و شناسه پیگیری سرویس نگه داشته می‌شود."/>

    <div class="mb-6 grid gap-4 sm:grid-cols-2">
        @foreach ($services as $svc)
            @php $c = $counts[$svc->value] ?? collect(); @endphp
            <div class="card p-5">
                <p class="text-sm font-bold text-stone-800">{{ $svc->label() }}</p>
                <div class="mt-3 flex flex-wrap gap-2">
                    @foreach ($statuses as $st)
                        @continue($st->value === 'unverified')
                        <x-ui.badge :tone="$st->tone()">{{ $st->label() }}: {{ fa_num((int) ($c[$st->value] ?? 0)) }}</x-ui.badge>
                    @endforeach
                </div>
            </div>
        @endforeach
    </div>

    <x-ui.card padding="p-0">
        <div class="grid gap-3 border-b border-stone-100 p-4 sm:grid-cols-2 lg:w-1/2">
            <select wire:model.live="service" class="field" aria-label="سرویس">
                <option value="">همه سرویس‌ها</option>
                @foreach ($services as $svc)<option value="{{ $svc->value }}">{{ $svc->label() }}</option>@endforeach
            </select>
            <select wire:model.live="status" class="field" aria-label="وضعیت">
                <option value="">همه وضعیت‌ها</option>
                <option value="manual_pending">در انتظار بررسی مدیر</option>
                @foreach ($statuses as $st)<option value="{{ $st->value }}">{{ $st->label() }}</option>@endforeach
            </select>
        </div>
        <div class="overflow-x-auto" wire:loading.class="opacity-60">
            @if ($rows->isEmpty())
                <x-ui.empty icon="id-card" title="موردی پیدا نشد"/>
            @else
                <table class="w-full min-w-[52rem] text-sm">
                    <thead class="bg-stone-50 text-right text-xs text-stone-500">
                        <tr>
                            <th class="px-5 py-2.5 font-semibold">عضو</th>
                            <th class="px-5 py-2.5 font-semibold">سرویس</th>
                            <th class="px-5 py-2.5 font-semibold">وضعیت</th>
                            <th class="px-5 py-2.5 font-semibold">کد نتیجه</th>
                            <th class="px-5 py-2.5 font-semibold">شناسه پیگیری</th>
                            <th class="px-5 py-2.5 font-semibold">تلاش</th>
                            <th class="px-5 py-2.5 font-semibold">آخرین بررسی</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-stone-100">
                        @foreach ($rows as $row)
                            <tr class="hover:bg-stone-50/60">
                                <td class="px-5 py-3">
                                    @can('members.view')
                                        <a href="{{ route('admin.users.show', $row->user) }}" class="font-semibold text-stone-900 hover:text-brand-700">{{ $row->user->fullName() }}</a>
                                    @else
                                        {{ $row->user->fullName() }}
                                    @endcan
                                </td>
                                <td class="px-5 py-3">{{ $row->service->label() }}</td>
                                <td class="px-5 py-3"><x-ui.badge :tone="$row->status->tone()">{{ $row->awaitingReview() ? 'در انتظار بررسی مدیر' : $row->status->label() }}</x-ui.badge></td>
                                <td class="px-5 py-3 font-mono text-xs" dir="ltr">{{ $row->status->value === 'pending' ? '—' : ($row->result_code ?? '—') }}</td>
                                <td class="px-5 py-3 font-mono text-xs" dir="ltr">{{ $row->provider_reference ?? '—' }}</td>
                                <td class="px-5 py-3">{{ fa_num($row->attempts) }}</td>
                                <td class="px-5 py-3 text-stone-500">{{ $row->checked_at ? \App\Support\Iran\Jalali::dateTime($row->checked_at) : '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>
        @if ($rows->hasPages())<div class="border-t border-stone-100 p-4">{{ $rows->links() }}</div>@endif
    </x-ui.card>
</div>
