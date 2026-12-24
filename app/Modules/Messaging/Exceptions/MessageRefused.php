<?php

namespace App\Modules\Messaging\Exceptions;

use RuntimeException;

class MessageRefused extends RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return match ($this->reason) {
            'closed' => 'این آشنایی پایان یافته است و ارسال پیام ممکن نیست.',
            'rate' => 'پیام‌ها خیلی سریع ارسال می‌شوند. کمی صبر کنید.',
            'contact' => 'برای امنیت شما، فرستادن شماره تماس، ایمیل، لینک یا شناسه شبکه‌های اجتماعی در پیام مجاز نیست.',
            'empty' => 'متن پیام را بنویسید.',
            'long' => 'پیام بیش از حد طولانی است.',
            'restricted' => 'امکان ارسال پیام برای حساب شما فعلاً محدود شده است.',
            default => 'ارسال پیام ممکن نیست.',
        };
    }
}
