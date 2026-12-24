<?php

/*
| Typed definitions of admin-editable settings. Values live in system_settings;
| a missing row means "use the default". Read with setting('key') or
| App\Support\Settings\Settings::get(). Types: int, bool, string, text.
| Later phases append their own groups here.
*/

return [

    'groups' => [
        'site' => 'اطلاعات سایت',
        'security' => 'امنیت و محدودیت‌ها',
        'members' => 'پروفایل و عکس اعضا',
        'identity' => 'احراز هویت',
        'matching' => 'تطبیق و گزارش‌ها',
        'introductions' => 'درخواست‌های آشنایی',
        'membership' => 'عضویت و اعتبار',
        'wallet' => 'کیف پول و پرداخت',
        'referrals' => 'معرفی دوستان',
        'messaging' => 'گفت‌وگو و اعلان',
        'retention' => 'نگهداری داده‌ها',
        'compatibility' => 'ارزیابی هم‌خوانی',
        'counseling' => 'مشاوره و نوبت‌دهی',
    ],

    'definitions' => [
        'site.tagline' => [
            'group' => 'site', 'type' => 'string', 'max' => 120,
            'default' => 'آشنایی محترمانه برای ازدواج',
            'label' => 'شعار سایت',
        ],
        'site.support_hours' => [
            'group' => 'site', 'type' => 'string', 'max' => 120,
            'default' => 'شنبه تا چهارشنبه، ۹ تا ۱۷',
            'label' => 'ساعات پاسخ‌گویی پشتیبانی',
        ],

        'otp.ttl_seconds' => [
            'group' => 'security', 'type' => 'int', 'min' => 60, 'max' => 900, 'default' => 180,
            'label' => 'مدت اعتبار کد تأیید (ثانیه)',
        ],
        'otp.max_attempts' => [
            'group' => 'security', 'type' => 'int', 'min' => 3, 'max' => 10, 'default' => 5,
            'label' => 'حداکثر تلاش نادرست برای هر کد',
        ],
        'otp.resend_cooldown_seconds' => [
            'group' => 'security', 'type' => 'int', 'min' => 30, 'max' => 600, 'default' => 90,
            'label' => 'فاصله مجاز ارسال دوباره کد (ثانیه)',
        ],
        'otp.max_per_mobile_per_hour' => [
            'group' => 'security', 'type' => 'int', 'min' => 2, 'max' => 20, 'default' => 5,
            'label' => 'حداکثر کد در ساعت برای هر شماره',
        ],
        'otp.max_per_ip_per_hour' => [
            'group' => 'security', 'type' => 'int', 'min' => 5, 'max' => 200, 'default' => 20,
            'label' => 'حداکثر کد در ساعت برای هر IP',
        ],
        'auth.login_max_attempts' => [
            'group' => 'security', 'type' => 'int', 'min' => 3, 'max' => 20, 'default' => 5,
            'label' => 'حداکثر تلاش ناموفق ورود پیش از قفل موقت',
        ],
        'auth.login_lockout_seconds' => [
            'group' => 'security', 'type' => 'int', 'min' => 60, 'max' => 3600, 'default' => 300,
            'label' => 'مدت قفل موقت ورود (ثانیه)',
        ],

        'profile.min_age' => [
            'group' => 'members', 'type' => 'int', 'min' => 18, 'max' => 30, 'default' => 18,
            'label' => 'حداقل سن عضویت',
        ],
        'photos.max_upload_kb' => [
            'group' => 'members', 'type' => 'int', 'min' => 512, 'max' => 10240, 'default' => 5120,
            'label' => 'حداکثر حجم عکس پروفایل (کیلوبایت)',
        ],

        'identity.direct_lookup' => [
            'group' => 'identity', 'type' => 'bool', 'default' => true,
            'label' => 'استعلام خودکار کد ملی و تطبیق موبایل با شاهکار به درخواست عضو (مدیر همیشه می‌تواند روش بررسی هر مرحله را انتخاب کند)',
        ],
        'identity.max_member_attempts_per_day' => [
            'group' => 'identity', 'type' => 'int', 'min' => 1, 'max' => 20, 'default' => 3,
            'label' => 'حداکثر تلاش استعلام توسط عضو در ۲۴ ساعت (هر مرحله)',
        ],
        'identity.auto_retry_max' => [
            'group' => 'identity', 'type' => 'int', 'min' => 0, 'max' => 10, 'default' => 4,
            'label' => 'تعداد تلاش خودکار پس از خطای موقت سرویس',
        ],
        'identity.auto_retry_base_minutes' => [
            'group' => 'identity', 'type' => 'int', 'min' => 1, 'max' => 120, 'default' => 5,
            'label' => 'فاصله اولین تلاش خودکار (دقیقه، هر بار دو برابر)',
        ],
        'identity.required_for_accept' => [
            'group' => 'identity', 'type' => 'bool', 'default' => false,
            'label' => 'احراز هویت برای پذیرش درخواست آشنایی هم لازم باشد',
        ],

        'matching.show_explanations' => [
            'group' => 'matching', 'type' => 'bool', 'default' => true,
            'label' => 'نمایش توضیح هم‌خوانی به اعضا',
        ],
        'reports.max_per_day' => [
            'group' => 'matching', 'type' => 'int', 'min' => 1, 'max' => 50, 'default' => 10,
            'label' => 'حداکثر گزارش تخلف هر عضو در ۲۴ ساعت',
        ],

        'introductions.expiry_days' => [
            'group' => 'introductions', 'type' => 'int', 'min' => 1, 'max' => 60, 'default' => 7,
            'label' => 'مهلت پاسخ به درخواست (روز)',
        ],
        'introductions.max_pending_outgoing' => [
            'group' => 'introductions', 'type' => 'int', 'min' => 1, 'max' => 100, 'default' => 10,
            'label' => 'حداکثر درخواست بی‌پاسخ ارسالی هم‌زمان',
        ],
        'introductions.max_daily_outgoing' => [
            'group' => 'introductions', 'type' => 'int', 'min' => 1, 'max' => 100, 'default' => 10,
            'label' => 'حداکثر درخواست ارسالی در ۲۴ ساعت',
        ],
        'introductions.max_weekly_outgoing' => [
            'group' => 'introductions', 'type' => 'int', 'min' => 1, 'max' => 500, 'default' => 30,
            'label' => 'حداکثر درخواست ارسالی در ۷ روز',
        ],
        'introductions.rejection_cooldown_days' => [
            'group' => 'introductions', 'type' => 'int', 'min' => 0, 'max' => 365, 'default' => 30,
            'label' => 'فاصله ارسال دوباره به کسی که درخواست را نپذیرفته (روز)',
        ],
        'introductions.refund_on_reject' => [
            'group' => 'introductions', 'type' => 'bool', 'default' => false,
            'label' => 'بازگشت اعتبار فرستنده در صورت رد درخواست',
        ],

        'membership.trial_days' => [
            'group' => 'membership', 'type' => 'int', 'min' => 0, 'max' => 365, 'default' => 30,
            'label' => 'طول دوره آزمایشی (روز)',
        ],
        'membership.trial_credits' => [
            'group' => 'membership', 'type' => 'int', 'min' => 0, 'max' => 50, 'default' => 3,
            'label' => 'اعتبار معرفی دوره آزمایشی',
        ],
        'membership.refund_validity_days' => [
            'group' => 'membership', 'type' => 'int', 'min' => 1, 'max' => 365, 'default' => 14,
            'label' => 'اعتبار بازگشتی که لات اصلی‌اش منقضی شده، چند روز معتبر بماند',
        ],

        'wallet.min_deposit_toman' => [
            'group' => 'wallet', 'type' => 'int', 'min' => 1000, 'max' => 1000000, 'default' => 10000,
            'label' => 'حداقل مبلغ شارژ کیف پول (تومان)',
        ],
        'wallet.max_deposit_toman' => [
            'group' => 'wallet', 'type' => 'int', 'min' => 10000, 'max' => 200000000, 'default' => 50000000,
            'label' => 'حداکثر مبلغ هر شارژ کیف پول (تومان)',
        ],

        'referrals.threshold' => [
            'group' => 'referrals', 'type' => 'int', 'min' => 1, 'max' => 50, 'default' => 5,
            'label' => 'تعداد معرفی موفق برای هر پاداش',
        ],
        'referrals.reward_days' => [
            'group' => 'referrals', 'type' => 'int', 'min' => 1, 'max' => 365, 'default' => 30,
            'label' => 'روزهای عضویت هر پاداش',
        ],
        'referrals.credits_per_friend' => [
            'group' => 'referrals', 'type' => 'int', 'min' => 0, 'max' => 100, 'default' => 1,
            'label' => 'اعتبار معرفی به ازای هر دوست تأییدشده (واریز هنگام رسیدن به حد نصاب)',
        ],
        'referrals.max_invites_per_day' => [
            'group' => 'referrals', 'type' => 'int', 'min' => 1, 'max' => 100, 'default' => 10,
            'label' => 'حداکثر دعوت هر عضو در ۲۴ ساعت',
        ],
        'referrals.invite_message' => [
            'group' => 'referrals', 'type' => 'text', 'max' => 300,
            'default' => 'سلام، :name شما را به هم‌مانا، سامانه آشنایی محترمانه برای ازدواج، دعوت کرده است. ثبت‌نام: :link',
            'label' => 'متن پیامک دعوت وقتی عضو بخواهد نامش بیاید (:name نام کوچک دعوت‌کننده، :link پیوند ثبت‌نام)',
        ],
        'referrals.invite_message_anonymous' => [
            'group' => 'referrals', 'type' => 'text', 'max' => 300,
            'default' => 'سلام، یکی از دوستانتان شما را به هم‌مانا، سامانه آشنایی محترمانه برای ازدواج، دعوت کرده است. ثبت‌نام: :link',
            'label' => 'متن پیامک دعوت بدون نام دعوت‌کننده (:link پیوند ثبت‌نام)',
        ],

        'messaging.block_contact_details' => [
            'group' => 'messaging', 'type' => 'bool', 'default' => true,
            'label' => 'جلوگیری از ارسال شماره تماس، ایمیل و لینک در پیام‌ها',
        ],
        'messaging.max_per_minute' => [
            'group' => 'messaging', 'type' => 'int', 'min' => 3, 'max' => 120, 'default' => 20,
            'label' => 'حداکثر پیام هر عضو در دقیقه',
        ],
        'membership.expiry_reminder_days' => [
            'group' => 'messaging', 'type' => 'int', 'min' => 1, 'max' => 30, 'default' => 3,
            'label' => 'یادآوری پایان عضویت، چند روز پیش از پایان',
        ],

        'account.deletion_grace_days' => [
            'group' => 'security', 'type' => 'int', 'min' => 7, 'max' => 90, 'default' => 30,
            'label' => 'مهلت لغو درخواست حذف حساب (روز)',
        ],
        'security.password_confirm_minutes' => [
            'group' => 'security', 'type' => 'int', 'min' => 5, 'max' => 120, 'default' => 15,
            'label' => 'اعتبار تأیید دوباره رمز برای کارهای حساس مدیریتی (دقیقه)',
        ],
        // Phase 8: data retention (zaryab:prune, daily). Ledgers, audit logs and consents are never pruned.
        'retention.otp_days' => [
            'group' => 'retention', 'type' => 'int', 'min' => 1, 'max' => 30, 'default' => 7,
            'label' => 'نگهداری کدهای تأیید پیامکی (روز)',
        ],
        'retention.sms_days' => [
            'group' => 'retention', 'type' => 'int', 'min' => 30, 'max' => 730, 'default' => 180,
            'label' => 'نگهداری گزارش پیامک‌های ارسالی (روز)',
        ],
        'retention.notifications_days' => [
            'group' => 'retention', 'type' => 'int', 'min' => 30, 'max' => 730, 'default' => 180,
            'label' => 'نگهداری اعلان‌های خوانده‌شده (روز)',
        ],
        'retention.compatibility_days' => [
            'group' => 'retention', 'type' => 'int', 'min' => 7, 'max' => 180, 'default' => 30,
            'label' => 'نگهداری نتایج محاسبه‌شده هم‌خوانی (روز؛ در صورت نیاز دوباره محاسبه می‌شود)',
        ],
        'retention.failed_jobs_days' => [
            'group' => 'retention', 'type' => 'int', 'min' => 7, 'max' => 90, 'default' => 30,
            'label' => 'نگهداری کارهای ناموفق صف (روز)',
        ],
        // Multi-dimensional compatibility (docs/COMPATIBILITY-DESIGN.md §5). Part of the ruleset hash.
        'compatibility.min_valid_domains' => [
            'group' => 'compatibility', 'type' => 'int', 'min' => 1, 'max' => 18, 'default' => 6,
            'label' => 'حداقل تعداد حوزه‌های معتبر برای محاسبهٔ هم‌خوانی کلی',
        ],
        'compatibility.min_weight_share_pct' => [
            'group' => 'compatibility', 'type' => 'int', 'min' => 10, 'max' => 100, 'default' => 50,
            'label' => 'حداقل سهم وزن حوزه‌های معتبر از کل (درصد) برای محاسبهٔ هم‌خوانی کلی',
        ],
        'compatibility.basic_required_for_requests' => [
            'group' => 'compatibility', 'type' => 'bool', 'default' => true,
            'label' => 'تکمیل پرسش‌های الزامی پرسشنامهٔ پایه برای ارسال درخواست آشنایی لازم است',
        ],

        // Counseling centers and bookings (docs/COUNSELING-DESIGN.md §5).
        'counseling.in_person_enabled' => [
            'group' => 'counseling', 'type' => 'bool', 'default' => true,
            'label' => 'امکان مشاوره حضوری',
        ],
        'counseling.online_enabled' => [
            'group' => 'counseling', 'type' => 'bool', 'default' => true,
            'label' => 'امکان مشاوره آنلاین',
        ],
        'counseling.default_session_minutes' => [
            'group' => 'counseling', 'type' => 'int', 'min' => 15, 'max' => 180, 'default' => 50,
            'label' => 'مدت پیش‌فرض هر جلسه (دقیقه)',
        ],
        'counseling.default_buffer_minutes' => [
            'group' => 'counseling', 'type' => 'int', 'min' => 0, 'max' => 60, 'default' => 10,
            'label' => 'فاصله پیش‌فرض بین دو جلسه (دقیقه)',
        ],
        'counseling.min_advance_hours' => [
            'group' => 'counseling', 'type' => 'int', 'min' => 0, 'max' => 168, 'default' => 12,
            'label' => 'حداقل فاصله رزرو تا زمان جلسه (ساعت)',
        ],
        'counseling.max_advance_days' => [
            'group' => 'counseling', 'type' => 'int', 'min' => 1, 'max' => 120, 'default' => 30,
            'label' => 'حداکثر چند روز آینده قابل رزرو است',
        ],
        'counseling.cancel_min_hours' => [
            'group' => 'counseling', 'type' => 'int', 'min' => 0, 'max' => 168, 'default' => 24,
            'label' => 'عضو تا چند ساعت پیش از جلسه می‌تواند نوبت تأییدشده را لغو کند',
        ],
        'counseling.member_max_active' => [
            'group' => 'counseling', 'type' => 'int', 'min' => 1, 'max' => 20, 'default' => 3,
            'label' => 'حداکثر نوبت فعال (در انتظار یا تأییدشده) هر عضو',
        ],
        'counseling.approval_requires_documents' => [
            'group' => 'counseling', 'type' => 'bool', 'default' => true,
            'label' => 'تأیید مرکز یا مشاور فقط پس از پذیرش همه مدارک الزامی ممکن باشد',
        ],
        'counseling.block_expired_license' => [
            'group' => 'counseling', 'type' => 'bool', 'default' => true,
            'label' => 'با پایان اعتبار پروانه، رزرو تازه برای مرکز یا مشاور بسته شود',
        ],
        'counseling.max_document_kb' => [
            'group' => 'counseling', 'type' => 'int', 'min' => 512, 'max' => 20480, 'default' => 5120,
            'label' => 'حداکثر حجم هر مدرک (کیلوبایت)',
        ],
    ],
];
