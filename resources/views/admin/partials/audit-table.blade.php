@php
    $labels = [
        'account.registered' => 'ثبت‌نام عضو',
        'account.suspended' => 'تعلیق حساب',
        'account.reactivated' => 'فعال‌سازی دوباره حساب',
        'auth.login' => 'ورود',
        'auth.login_failed' => 'ورود ناموفق',
        'auth.logout' => 'خروج',
        'auth.password_reset' => 'بازیابی رمز عبور',
        'auth.password_changed' => 'تغییر رمز عبور',
        'auth.sessions_terminated' => 'خروج از دستگاه‌های دیگر',
        'roles.updated' => 'تغییر نقش‌ها',
        'settings.updated' => 'تغییر تنظیمات',
        'staff.created' => 'ایجاد کاربر سامانه',
        'account.deactivated' => 'غیرفعال‌سازی حساب',
        'account.restored' => 'فعال شدن دوباره با ورود',
        'account.deletion_requested' => 'درخواست حذف حساب',
        'account.deletion_cancelled' => 'لغو درخواست حذف',
        'account.anonymised' => 'پاک‌سازی اطلاعات حساب',
        'moderation.warned' => 'ثبت اخطار',
        'moderation.restricted' => 'اعمال محدودیت',
        'moderation.restriction_lifted' => 'برداشتن محدودیت',
        'legal.draft_created' => 'پیش‌نویس سند حقوقی',
        'legal.published' => 'انتشار نسخه سند حقوقی',
        'legal.draft_discarded' => 'حذف پیش‌نویس سند حقوقی',
        'legal.reaccepted' => 'پذیرش نسخه تازه قوانین',
        'providers.updated' => 'تغییر تنظیمات سرویس‌دهنده',
        'providers.cleared' => 'حذف تنظیم سرویس‌دهنده',
        'auth.password_confirm_failed' => 'تأیید رمز ناموفق',
    ];
@endphp
@if ($logs->isEmpty())
    <x-ui.empty icon="document" title="رخدادی ثبت نشده است"/>
@else
    <div class="overflow-x-auto">
        <table class="w-full min-w-[40rem] text-sm">
            <thead class="bg-stone-50 text-right text-xs text-stone-500">
                <tr>
                    <th scope="col" class="px-5 py-2.5 font-semibold">زمان</th>
                    <th scope="col" class="px-5 py-2.5 font-semibold">رخداد</th>
                    <th scope="col" class="px-5 py-2.5 font-semibold">انجام‌دهنده</th>
                    <th scope="col" class="px-5 py-2.5 font-semibold">جزئیات</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-stone-100">
                @foreach ($logs as $log)
                    <tr class="align-top">
                        <td class="px-5 py-3 whitespace-nowrap text-stone-500">{{ \App\Support\Iran\Jalali::dateTime($log->created_at) }}</td>
                        <td class="px-5 py-3">
                            <span class="font-semibold text-stone-800">{{ $labels[$log->action] ?? $log->action }}</span>
                            @if ($log->subject_type === 'user' && $log->subject_id)
                                <span class="text-stone-400">·</span>
                                <a href="{{ route('admin.users.show', $log->subject_id) }}" class="text-brand-700 hover:underline">کاربر {{ fa_num($log->subject_id) }}</a>
                            @endif
                        </td>
                        <td class="px-5 py-3 text-stone-700">{{ $log->actor?->fullName() ?? 'سامانه' }}</td>
                        <td class="px-5 py-3 text-xs text-stone-500">
                            @if ($log->properties)
                                @foreach ($log->properties as $key => $value)
                                    <div><span class="text-stone-400">{{ $key }}:</span> {{ is_array($value) ? json_encode($value, JSON_UNESCAPED_UNICODE) : (is_bool($value) ? ($value ? 'بله' : 'خیر') : $value) }}</div>
                                @endforeach
                            @endif
                            @if ($log->ip)<div dir="ltr" class="text-right text-stone-400">{{ $log->ip }}</div>@endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
