<?php

/*
| SMS templates. `:name` placeholders are replaced from the params passed to
| SmsService::sendTemplate(). `sensitive` templates are never stored in sms_messages.
| `provider_template` templates are sent through the provider's verification line
| (e.g. Kavenegar verify/lookup) with `tokens` in order.
| Admin-editable templates arrive in Phase 6 (notification templates).
*/

return [
    'templates' => [
        'otp_credit_transfer' => [
            'text' => "هم‌مانا\nکد تأیید انتقال: :code\nانتقال :amount اعتبار معرفی به شماره با چهار رقم پایانی :last4. اگر درخواست نداده‌اید، کد را در اختیار هیچ‌کس نگذارید.",
            'tokens' => ['code', 'amount', 'last4'],
            'sensitive' => true,
            'provider_template' => true,
        ],
        'otp_registration' => [
            'text' => "هم‌مانا\nکد تأیید ثبت‌نام: :code\nاین کد را در اختیار دیگران قرار ندهید.",
            'tokens' => ['code'],
            'sensitive' => true,
            'provider_template' => true,
        ],
        'otp_password_reset' => [
            'text' => "هم‌مانا\nکد بازیابی رمز عبور: :code\nاگر شما درخواست نداده‌اید، این پیام را نادیده بگیرید.",
            'tokens' => ['code'],
            'sensitive' => true,
            'provider_template' => true,
        ],
        'otp_family_join' => [
            'text' => "هم‌مانا\nکد تأیید پیوستن به عنوان عضو خانواده: :code\nاین کد را در اختیار دیگران قرار ندهید.",
            'tokens' => ['code'],
            'sensitive' => true,
            'provider_template' => true,
        ],
        'account_suspended' => [
            'text' => "هم‌مانا\nحساب کاربری شما تعلیق شد. برای پیگیری با پشتیبانی تماس بگیرید.",
        ],
        'account_reactivated' => [
            'text' => "هم‌مانا\nحساب کاربری شما دوباره فعال شد.",
        ],
        // Introduction notices carry no names: the SMS only invites the member to sign in.
        'intro_received' => [
            'text' => "هم‌مانا\nیک درخواست آشنایی تازه دارید. برای دیدن آن وارد حساب خود شوید.",
        ],
        'intro_accepted' => [
            'text' => "هم‌مانا\nدرخواست آشنایی شما پذیرفته شد. برای ادامه وارد حساب خود شوید.",
        ],
        // The invitation text itself is the admin setting `referrals.invite_message`.
        'referral_invite' => [
            'text' => ':message',
        ],
        'message_received' => [
            'text' => "هم‌مانا\nپیام تازه‌ای در گفت‌وگوهای هم‌مانا دارید.",
        ],
        'membership_expiring' => [
            'text' => "هم‌مانا\nعضویت شما :days روز دیگر به پایان می‌رسد. برای ادامه، بسته عضویت را تمدید کنید.",
        ],
        'family_invite' => [
            'text' => "هم‌مانا\n:member شما را برای همراهی در هم‌مانا دعوت کرده است. پیوند پذیرش: :link",
        ],
        'counseling_update' => [
            'text' => "هم‌مانا\nپرونده مشاوره شما به‌روز شد. برای جزئیات وارد حساب خود شوید.",
        ],
        'counselor_account' => [
            'text' => "هم‌مانا\nحساب مشاور شما ساخته شد. برای تعیین رمز عبور از «فراموشی رمز» استفاده کنید: :link",
        ],
        'center_application_update' => [
            'text' => "هم‌مانا\nوضعیت درخواست عضویت مرکز مشاوره شما تغییر کرد. برای جزئیات وارد پنل مرکز شوید.",
        ],
        'center_counselor_update' => [
            'text' => "هم‌مانا\nوضعیت بررسی یکی از مشاوران مرکز شما تغییر کرد. برای جزئیات وارد پنل مرکز شوید.",
        ],
        'center_new_booking' => [
            'text' => "هم‌مانا\nدرخواست نوبت مشاوره تازه‌ای برای مرکز شما ثبت شد. برای بررسی وارد پنل مرکز شوید.",
        ],
        'appointment_update' => [
            'text' => "هم‌مانا\nوضعیت نوبت مشاوره شما تغییر کرد. برای جزئیات وارد حساب خود شوید.",
        ],
        'center_account' => [
            'text' => "هم‌مانا\nحسابی برای همکاری شما با یک مرکز مشاوره در هم‌مانا ساخته شد. برای تعیین رمز عبور از «فراموشی رمز» استفاده کنید: :link",
        ],
        'password_changed' => [
            'text' => "هم‌مانا\nرمز عبور حساب شما تغییر کرد. اگر این کار را شما انجام نداده‌اید، فوراً با پشتیبانی تماس بگیرید.",
        ],
        'member_warning' => [
            'text' => "هم‌مانا\nیک اخطار برای حساب شما ثبت شد. برای دیدن متن آن وارد حساب خود شوید.",
        ],
        'account_restricted' => [
            'text' => "هم‌مانا\nبخشی از امکانات حساب شما محدود شد. برای جزئیات وارد حساب خود شوید.",
        ],
        'deletion_requested' => [
            'text' => "هم‌مانا\nدرخواست حذف حساب شما ثبت شد و :days روز دیگر انجام می‌شود. برای لغو کافی است وارد حساب خود شوید.",
        ],
        'deletion_cancelled' => [
            'text' => "هم‌مانا\nبا ورود شما، درخواست حذف حساب لغو شد و حساب دوباره فعال است.",
        ],
    ],
];
