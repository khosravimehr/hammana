<div>
    <x-ui.page-header title="درخواست‌های آشنایی" description="همه درخواست‌ها و تاریخچه وضعیت آن‌ها. تغییر وضعیت فقط از مسیرهای مجاز انجام می‌شود."/>

    @if ($notice)
        <x-ui.alert tone="success" class="mb-6">{{ $notice }}</x-ui.alert>
    @endif

    <div class="mb-6 flex flex-wrap gap-2">
        @foreach ($statuses as $s)
            <x-ui.badge :tone="$s->tone()" class="text-sm">{{ $s->label() }}: {{ fa_num((int) ($counts[$s->value] ?? 0)) }}</x-ui.badge>
        @endforeach
    </div>

    <x-ui.card padding="p-0">
        <div class="grid gap-3 border-b border-stone-100 p-4 sm:grid-cols-2 lg:w-1/2">
            <select wire:model.live="status" class="field" aria-label="وضعیت">
                <option value="">همه وضعیت‌ها</option>
                @foreach ($statuses as $s)<option value="{{ $s->value }}">{{ $s->label() }}</option>@endforeach
            </select>
            <input type="text" wire:model.live.debounce.400ms="userId" class="field" dir="ltr" placeholder="شناسه عضو" aria-label="شناسه عضو">
        </div>
        <div class="overflow-x-auto" wire:loading.class="opacity-60">
            @if ($rows->isEmpty())
                <x-ui.empty icon="heart" title="درخواستی پیدا نشد"/>
            @else
                <table class="w-full min-w-[52rem] text-sm">
                    <thead class="bg-stone-50 text-right text-xs text-stone-500">
                        <tr>
                            <th class="px-5 py-2.5 font-semibold">#</th>
                            <th class="px-5 py-2.5 font-semibold">فرستنده</th>
                            <th class="px-5 py-2.5 font-semibold">گیرنده</th>
                            <th class="px-5 py-2.5 font-semibold">وضعیت</th>
                            <th class="px-5 py-2.5 font-semibold">ارسال</th>
                            <th class="px-5 py-2.5 font-semibold">مهلت / پایان</th>
                            <th class="px-5 py-2.5"><span class="sr-only">جزئیات</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-stone-100">
                        @foreach ($rows as $r)
                            <tr wire:key="ir-{{ $r->id }}">
                                <td class="px-5 py-3 text-stone-400">{{ fa_num($r->id) }}</td>
                                <td class="px-5 py-3">{{ $r->sender->fullName() }}</td>
                                <td class="px-5 py-3">{{ $r->recipient->fullName() }}</td>
                                <td class="px-5 py-3"><x-ui.badge :tone="$r->status->tone()">{{ $r->status->label() }}</x-ui.badge>@if ($r->mutual) <span class="text-xs text-stone-500">دوطرفه</span>@endif</td>
                                <td class="px-5 py-3 text-stone-500">{{ fa_date($r->created_at) }}</td>
                                <td class="px-5 py-3 text-stone-500">{{ $r->status->value === 'pending' ? fa_date($r->expires_at) : fa_date($r->ended_at ?? $r->responded_at ?? $r->updated_at) }}</td>
                                <td class="px-5 py-3 text-left"><x-ui.button size="sm" variant="secondary" wire:click="open({{ $r->id }})">جزئیات</x-ui.button></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>
        @if ($rows->hasPages())<div class="border-t border-stone-100 p-4">{{ $rows->links() }}</div>@endif
    </x-ui.card>

    <x-ui.modal model="showDetail" title="جزئیات درخواست" max-width="max-w-xl">
        @if ($current)
            <dl class="space-y-2 text-sm">
                <div class="flex justify-between gap-3"><dt class="text-stone-500">فرستنده</dt><dd>@can('members.view')<a class="font-semibold text-brand-700 hover:underline" href="{{ route('admin.users.show', $current->sender) }}">{{ $current->sender->fullName() }}</a>@else{{ $current->sender->fullName() }}@endcan</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-stone-500">گیرنده</dt><dd>@can('members.view')<a class="font-semibold text-brand-700 hover:underline" href="{{ route('admin.users.show', $current->recipient) }}">{{ $current->recipient->fullName() }}</a>@else{{ $current->recipient->fullName() }}@endcan</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-stone-500">وضعیت</dt><dd><x-ui.badge :tone="$current->status->tone()">{{ $current->status->label() }}</x-ui.badge></dd></div>
                @if ($current->end_reason)<div class="flex justify-between gap-3"><dt class="text-stone-500">دلیل پایان</dt><dd>{{ $current->end_reason }}</dd></div>@endif
            </dl>
            <h3 class="mt-5 mb-2 text-sm font-bold text-stone-800">تاریخچه وضعیت</h3>
            <ol class="space-y-2 border-s-2 border-stone-200 ps-4 text-sm">
                @foreach ($current->history as $h)
                    <li>
                        <span class="font-semibold">{{ $h->to_status->label() }}</span>
                        <span class="text-xs text-stone-500">· {{ \App\Support\Iran\Jalali::dateTime($h->created_at) }} · {{ $h->actor?->fullName() ?? 'سامانه' }}</span>
                        @if ($h->reason)<span class="block text-xs text-stone-500">{{ $h->reason === 'mutual' ? 'پذیرش از طریق درخواست دوطرفه' : $h->reason }}</span>@endif
                    </li>
                @endforeach
            </ol>
            @if ($current->status->isActive())
                @can('introductions.manage')
                    <form id="close-intro-form" wire:submit="close" class="mt-5 space-y-1.5 border-t border-stone-100 pt-4">
                        <label for="close-reason" class="block text-sm font-semibold text-stone-700">بستن درخواست توسط مدیر</label>
                        <textarea id="close-reason" wire:model="reason" rows="2" class="field @error('reason') field-invalid @enderror" placeholder="دلیل (در تاریخچه ثبت می‌شود)"></textarea>
                        @error('reason')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
                        <p class="text-xs text-stone-500">بستن درخواست در انتظار، اعتبار فرستنده را برمی‌گرداند.</p>
                    </form>
                @endcan
            @endif
        @endif
        <x-slot:footer>
            <x-ui.button variant="secondary" size="sm" x-on:click="open = false">بستن پنجره</x-ui.button>
            @if ($current && $current->status->isActive())
                @can('introductions.manage')
                    <x-ui.button type="submit" form="close-intro-form" size="sm" variant="danger" target="close">بستن درخواست</x-ui.button>
                @endcan
            @endif
        </x-slot:footer>
    </x-ui.modal>
</div>
