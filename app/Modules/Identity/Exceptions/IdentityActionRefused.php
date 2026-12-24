<?php

namespace App\Modules\Identity\Exceptions;

use RuntimeException;

/** A member/admin identity action that business rules do not allow right now. */
class IdentityActionRefused extends RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct($reason);
    }

    /** Persian, deliberately generic where the reason is sensitive. */
    public function userMessage(): string
    {
        return match ($this->reason) {
            'provider_unavailable' => 'سرویس استعلام این مرحله پیکربندی نشده است. از بررسی دستی استفاده کنید.',
            'stale_review' => 'درخواست تغییر کرده یا قبلاً بررسی شده است. صفحه را تازه کنید.',
            'invalid_national_id' => 'کد ملی واردشده معتبر نیست.',
            // Never confirm that another account holds this national ID.
            'duplicate' => 'ثبت این کد ملی برای حساب شما ممکن نیست. اگر فکر می‌کنید اشتباهی رخ داده، با پشتیبانی تماس بگیرید.',
            'locked' => 'اطلاعات هویتی پس از تأیید استعلام قابل ویرایش نیست. برای اصلاح با پشتیبانی تماس بگیرید.',
            'missing_data' => 'پیش از استعلام، کد ملی، تاریخ تولد و نام خود را کامل کنید.',
            'requires_a' => 'ابتدا مرحله استعلام هویت باید تأیید شود.',
            'in_progress' => 'استعلام در حال انجام است؛ چند لحظه صبر کنید.',
            'already_verified' => 'این مرحله قبلاً تأیید شده است.',
            'daily_limit' => 'تعداد تلاش‌های امروز به سقف رسیده است. لطفاً فردا دوباره تلاش کنید یا با پشتیبانی تماس بگیرید.',
            'not_retryable' => 'این استعلام در وضعیتی نیست که بتوان آن را تکرار کرد.',
            default => 'درخواست قابل انجام نیست.',
        };
    }
}
