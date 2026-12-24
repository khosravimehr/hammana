<?php

/*
| Deployment-level configuration (env driven). Business rules that administrators
| change at runtime live in config/zaryab-settings.php + the system_settings table.
*/

return [

    /*
    | Secret for keyed hashes (HMAC) used for duplicate detection of sensitive values
    | (national ID, phone numbers in logs) and OTP codes. It must stay stable: changing it
    | breaks duplicate detection. Required in production; local falls back to APP_KEY.
    */
    'hash_key' => env('ZARYAB_HASH_KEY', env('APP_KEY')),

    'support_phone' => env('ZARYAB_SUPPORT_PHONE', '021-00000000'),

    'sms' => [
        // kavenegar | fake (fake is refused when APP_ENV=production)
        'driver' => env('SMS_DRIVER', 'fake'),

        'kavenegar' => [
            'api_key' => env('KAVENEGAR_API_KEY'),
            'sender' => env('KAVENEGAR_SENDER'),
            'base_url' => env('KAVENEGAR_BASE_URL', 'https://api.kavenegar.com/v1'),
            // Kavenegar "verify/lookup" template names, per hammana template key.
            'templates' => [
                'otp' => env('KAVENEGAR_OTP_TEMPLATE', 'zaryab-otp'),
            ],
            'timeout' => 10,
        ],

        'fake' => [
            'outbox' => storage_path('app/dev-sms/outbox.json'),
            'keep' => 50,
        ],
    ],

    'registration' => [
        // How long a verified mobile number stays valid while the user finishes the form.
        'verified_mobile_ttl_minutes' => 30,
    ],

    /*
    | Identity verification providers (Phase 2).
    | Service A: national identity inquiry (national ID + birth date → registry names).
    | Service B: mobile ownership / Shahkar (national ID + mobile → match).
    | Drivers: zohal | fake (fake is refused when APP_ENV=production).
    */
    'identity' => [
        'driver_a' => env('IDENTITY_A_DRIVER', 'fake'),
        'driver_b' => env('IDENTITY_B_DRIVER', 'fake'),

        'zohal' => [
            'base_url' => env('ZOHAL_BASE_URL', 'https://service.zohal.io/api/v0/services/inquiry'),
            'token' => env('ZOHAL_TOKEN'),
            'paths' => [
                'national_identity' => env('ZOHAL_PATH_NATIONAL_IDENTITY', 'national_identity_inquiry'),
                'shahkar' => env('ZOHAL_PATH_SHAHKAR', 'shahkar'),
            ],
            'timeout' => (int) env('ZOHAL_TIMEOUT', 15),
        ],

        /*
        | Deterministic local scenarios keyed by (checksum-valid) national ID.
        | Any other valid national ID matches, without returning names.
        */
        'fake' => [
            'scenarios' => [
                '0010000003' => 'a_not_found',
                '0010000011' => 'a_name_mismatch',
                '0010000021' => 'a_error',
                '0010000038' => 'b_mismatch',
                '0010000046' => 'b_error',
            ],
        ],
    ],

    /*
    | Payment gateway (Phase 5). Drivers: zarinpal | fake (fake is refused in production).
    | Amounts are Rials. Use the Zarinpal sandbox URLs for staging.
    */
    'payments' => [
        'driver' => env('PAYMENT_DRIVER', 'fake'),
        'zarinpal' => [
            'merchant_id' => env('ZARINPAL_MERCHANT_ID'),
            'api_url' => env('ZARINPAL_API_URL', 'https://payment.zarinpal.com/pg/v4/payment'),
            'startpay_url' => env('ZARINPAL_STARTPAY_URL', 'https://payment.zarinpal.com/pg/StartPay'),
            'timeout' => (int) env('ZARINPAL_TIMEOUT', 15),
        ],
    ],

    'photos' => [
        'disk' => env('PHOTOS_DISK', 'photos'),
        'max_edge' => 1200,          // px, long edge of the stored image
        'thumb_edge' => 360,         // px, square thumbnail
        'min_edge' => 300,           // px, smallest accepted short edge
        'max_pixels' => 40_000_000,  // decompression-bomb guard, checked before decoding
    ],

    /*
    | Optional Google sign-in (links to existing accounts only; ARCHITECTURE §8.16).
    | Enabled only when both credentials are set; otherwise no Google button is shown.
    */
    'google' => [
        'enabled' => filled(env('GOOGLE_CLIENT_ID')) && filled(env('GOOGLE_CLIENT_SECRET')),
    ],

    /*
    | Operations (Phase 8): health checks used by /up, zaryab:health and zaryab:doctor.
    | expect_workers: report missing scheduler/queue heartbeats (on by default in production).
    */
    'ops' => [
        'expect_workers' => (bool) env('ZARYAB_EXPECT_WORKERS', env('APP_ENV') === 'production'),
        'heartbeat_max_age' => ['scheduler' => 180, 'queue' => 600],  // seconds
        'queue_backlog_max_seconds' => 600,
        'min_free_disk_mb' => (int) env('ZARYAB_MIN_FREE_DISK_MB', 1024),
        // Proxies/CDN allowed to set X-Forwarded-* (comma separated IPs/CIDRs). Nginx on the same host by default.
        'trusted_proxies' => env('TRUSTED_PROXIES', '127.0.0.1,::1'),
    ],
];
