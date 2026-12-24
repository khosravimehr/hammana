<div>
    <x-ui.page-header title="معرفی دوستان" description="دعوت‌ها، معرفی‌های موفق و نشانه‌های مشکوک. قواعد پاداش و متن پیامک در «تنظیمات» قابل تغییر است."/>

    @if ($notice)
        <x-ui.alert tone="info" class="mb-6">{{ $notice }}</x-ui.alert>
    @endif

    <div class="mb-5 flex flex-wrap gap-2" role="tablist">
        @foreach (['' => 'همه', 'invited' => 'دعوت‌شده', 'registered' => 'ثبت‌نام‌کرده', 'qualified' => 'موفق', 'rejected' => 'نامعتبر'] as $key => $label)
            <button type="button" role="tab" wire:click="$set('status', '{{ $key }}')" aria-selected="{{ $status === $key ? 'true' : 'false' }}" @class([
                'rounded-xl px-4 py-2 text-sm font-semibold transition',
                'bg-brand-700 text-white' => $status === $key,
                'bg-white text-stone-600 ring-1 ring-stone-200 hover:text-stone-900' => $status !== $key,
            ])>{{ $label }}@if ($key !== '') ({{ fa_num((int) ($counts[$key] ?? 0)) }})@endif</button>
        @endforeach
    </div>

    <x-ui.card padding="p-0">
        <div class="overflow-x-auto">
            @if ($rows->isEmpty())
                <x-ui.empty icon="users" title="دعوتی ثبت نشده است"/>
            @else
                <table class="w-full min-w-[52rem] text-sm">
                    <thead class="bg-stone-50 text-right text-xs text-stone-500">
                        <tr><th class="px-5 py-2.5">دعوت‌کننده</th><th class="px-5 py-2.5">شماره دعوت‌شده</th><th class="px-5 py-2.5">عضو ثبت‌نام‌کرده</th><th class="px-5 py-2.5">وضعیت</th><th class="px-5 py-2.5">نشانه‌ها</th><th class="px-5 py-2.5">زمان</th><th class="px-5 py-2.5"></th></tr>
                    </thead>
                    <tbody class="divide-y divide-stone-100">
                        @foreach ($rows as $r)
                            <tr wire:key="rf-{{ $r->id }}">
                                <td class="px-5 py-2.5">{{ $r->referrer->fullName() }}</td>
                                <td class="px-5 py-2.5" dir="ltr">{{ fa_num($r->invitee_mobile_masked) }}</td>
                                <td class="px-5 py-2.5">{{ $r->invitee?->fullName() ?? '—' }}</td>
                                <td class="px-5 py-2.5"><x-ui.badge :tone="$r->statusTone()">{{ $r->statusLabel() }}</x-ui.badge>@if ($r->referral_reward_id)<span class="block text-xs text-stone-500">پاداش داده شد</span>@endif</td>
                                <td class="px-5 py-2.5">
                                    @foreach ($flags[$r->id] as $flag)
                                        <x-ui.badge tone="danger">{{ ['same_ip' => 'IP مشترک', 'invitee_suspended' => 'دعوت‌شده تعلیق شده', 'burst' => 'دعوت انبوه'][$flag] ?? $flag }}</x-ui.badge>
                                    @endforeach
                                </td>
                                <td class="px-5 py-2.5 text-stone-500">{{ fa_date($r->created_at) }}</td>
                                <td class="px-5 py-2.5 text-left">
                                    @if ($r->status !== 'rejected' && ! $r->referral_reward_id)
                                        @can('referrals.manage')<x-ui.button size="sm" variant="ghost" class="text-red-700" wire:click="reject({{ $r->id }})" wire:confirm="این معرفی نامعتبر اعلام شود؟">نامعتبر</x-ui.button>@endcan
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>
        @if ($rows->hasPages())<div class="border-t border-stone-100 p-4">{{ $rows->links() }}</div>@endif
    </x-ui.card>
</div>
