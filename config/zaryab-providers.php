<?php

/*
| Provider settings editable in the admin panel (providers.configure, super admin).
| Keys are config paths; a saved value overrides the .env value at boot
| (App\Support\Settings\ProviderSettings). Secrets are encrypted at rest and never
| shown again after saving. "fake" drivers are not offered in production.
*/

return [
    'sms' => [
        'label' => 'سرویس پیامک',
        'description' => 'ارسال کدهای تأیید و اطلاع‌رسانی‌ها.',
        'fields' => [
            'zaryab.sms.driver' => ['label' => 'سرویس فعال', 'type' => 'driver', 'options' => ['kavenegar' => 'کاوه‌نگار', 'fake' => 'آزمایشی (صندوق محلی)']],
            'zaryab.sms.kavenegar.api_key' => ['label' => 'کلید API کاوه‌نگار', 'type' => 'secret'],
            'zaryab.sms.kavenegar.sender' => ['label' => 'شماره فرستنده', 'type' => 'text', 'rules' => ['nullable', 'regex:/^\d{4,20}$/']],
            'zaryab.sms.kavenegar.templates.otp' => ['label' => 'نام قالب کد تأیید (verify/lookup)', 'type' => 'text', 'rules' => ['nullable', 'regex:/^[A-Za-z0-9_-]{2,60}$/']],
        ],
    ],
    'identity' => [
        'label' => 'سرویس احراز هویت',
        'description' => 'استعلام هویت (سرویس الف) و تطبیق کد ملی با موبایل (سرویس ب).',
        'fields' => [
            'zaryab.identity.driver_a' => ['label' => 'سرویس الف: استعلام هویت', 'type' => 'driver', 'options' => ['zohal' => 'زحل', 'fake' => 'آزمایشی']],
            'zaryab.identity.driver_b' => ['label' => 'سرویس ب: تطبیق موبایل (شاهکار)', 'type' => 'driver', 'options' => ['zohal' => 'زحل', 'fake' => 'آزمایشی']],
            'zaryab.identity.zohal.token' => ['label' => 'توکن زحل', 'type' => 'secret'],
            'zaryab.identity.zohal.base_url' => ['label' => 'نشانی پایه API زحل', 'type' => 'url'],
        ],
    ],
    'payments' => [
        'label' => 'درگاه پرداخت',
        'description' => 'شارژ کیف پول و خرید بسته.',
        'fields' => [
            'zaryab.payments.driver' => ['label' => 'درگاه فعال', 'type' => 'driver', 'options' => ['zarinpal' => 'زرین‌پال', 'fake' => 'بانک آزمایشی']],
            'zaryab.payments.zarinpal.merchant_id' => ['label' => 'مرچنت کد زرین‌پال', 'type' => 'secret'],
            'zaryab.payments.zarinpal.api_url' => ['label' => 'نشانی API (برای سندباکس تغییر دهید)', 'type' => 'url'],
            'zaryab.payments.zarinpal.startpay_url' => ['label' => 'نشانی صفحه پرداخت', 'type' => 'url'],
        ],
    ],
];
