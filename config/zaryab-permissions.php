<?php

/*
| Permission catalog and role → permission map. Synced idempotently by
| RolesAndPermissionsSeeder (php artisan db:seed --class=RolesAndPermissionsSeeder).
| super_admin bypasses every permission check through Gate::before.
*/

return [

    'roles' => [
        'member' => 'عضو',
        'counselor' => 'مشاور',
        'center_manager' => 'کاربر مرکز مشاوره',
        'support_operator' => 'کارشناس پشتیبانی',
        'moderator' => 'ناظر محتوا',
        'administrator' => 'مدیر سامانه',
        'super_admin' => 'مدیر ارشد',
        'family' => 'عضو خانواده (فقط مشاهده)',
    ],

    // Roles that may sign in to /admin.
    'staff_roles' => ['support_operator', 'moderator', 'administrator', 'super_admin'],

    'permissions' => [
        'پنل مدیریت' => [
            'admin.access' => 'ورود به پنل مدیریت',
            'stats.view' => 'مشاهده آمار',
        ],
        'اعضا' => [
            'members.view' => 'مشاهده اعضا',
            'members.suspend' => 'تعلیق و فعال‌سازی حساب',
            'members.restrict' => 'اعمال محدودیت بر اعضا',
        ],
        'احراز هویت' => [
            'identity.view' => 'مشاهده وضعیت احراز هویت',
            'identity.retry' => 'انجام و تکرار استعلام مستقیم هویت',
            'identity.override' => 'تأیید، رد و بازنشانی دستی احراز هویت',
        ],
        'پرسشنامه و تطبیق' => [
            'questionnaires.manage' => 'مدیریت پرسشنامه‌ها',
            'questionnaires.publish' => 'انتشار نسخه‌های پرسشنامه',
            'compatibility.reports' => 'گزارش‌های ارزیابی هم‌خوانی',
            'matching.manage' => 'مدیریت قواعد تطبیق',
            'profile_attributes.manage' => 'مدیریت فیلدهای پروفایل',
        ],
        'معرفی‌ها' => [
            'introductions.view' => 'مشاهده درخواست‌های معرفی',
            'introductions.manage' => 'مدیریت درخواست‌ها و تنظیمات معرفی',
        ],
        'عضویت و اعتبار' => [
            'membership.manage' => 'تنظیم دوره آزمایشی و بسته عضویت',
            'credits.view' => 'مشاهده تراکنش‌های اعتبار',
            'credits.adjust' => 'اصلاح دستی اعتبار',
        ],
        'کیف پول و پرداخت' => [
            'payments.view' => 'مشاهده پرداخت‌ها و کیف پول',
            'payments.refund' => 'بازپرداخت',
            'payments.configure' => 'تنظیم درگاه‌های پرداخت',
        ],
        'معرفی دوستان' => [
            'referrals.view' => 'مشاهده دعوت‌ها',
            'referrals.manage' => 'تنظیم قواعد پاداش دعوت',
        ],
        'مشاوره' => [
            'counseling.view' => 'مشاهده مراکز، مشاوران و نوبت‌ها',
            'counseling.manage' => 'مدیریت مراکز و مشاوران',
            'counseling.review' => 'تأیید، رد و تعلیق مراکز و مشاوران',
        ],
        'نظارت و گزارش‌ها' => [
            'reports.view' => 'مشاهده گزارش‌های تخلف',
            'reports.handle' => 'رسیدگی به گزارش‌ها',
            'photos.moderate' => 'بررسی عکس‌های پروفایل',
        ],
        'تنظیمات سامانه' => [
            'settings.manage' => 'ویرایش تنظیمات کسب‌وکار',
            'providers.configure' => 'تنظیم سرویس‌دهنده‌های پیامک و استعلام',
            'legal.manage' => 'مدیریت قوانین و حریم خصوصی',
            'notifications.manage' => 'مدیریت قالب‌های اطلاع‌رسانی',
        ],
        'کاربران سامانه و امنیت' => [
            'roles.view' => 'مشاهده نقش‌ها و دسترسی‌ها',
            'roles.assign' => 'تخصیص نقش به کاربران',
            'audit.view' => 'مشاهده گزارش رخدادها',
        ],
    ],

    'role_permissions' => [
        'member' => [],
        'family' => [],
        'counselor' => [],
        'center_manager' => [],
        'support_operator' => [
            'admin.access', 'members.view', 'identity.view', 'introductions.view',
            'credits.view', 'payments.view', 'referrals.view', 'reports.view', 'counseling.view',
        ],
        'moderator' => [
            'admin.access', 'members.view', 'members.restrict', 'reports.view',
            'reports.handle', 'photos.moderate', 'introductions.view',
        ],
        // Everything except role assignment and provider credentials.
        'administrator' => ['*', '!roles.assign', '!providers.configure'],
        'super_admin' => ['*'],
    ],
];
