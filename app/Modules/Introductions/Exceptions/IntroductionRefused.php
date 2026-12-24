<?php

namespace App\Modules\Introductions\Exceptions;

use RuntimeException;

/** A request action the rules do not allow; userMessage() explains it in Persian. */
class IntroductionRefused extends RuntimeException
{
    /** @param array<string, int|string> $context */
    public function __construct(public readonly string $reason, public readonly array $context = [])
    {
        parent::__construct($reason);
    }

    public function userMessage(): string
    {
        return match ($this->reason) {
            'identity' => 'برای ارسال درخواست آشنایی، هر دو مرحله احراز هویت باید تأیید شده باشد.',
            'identity_accept' => 'برای پذیرش درخواست، ابتدا احراز هویت خود را کامل کنید.',
            'membership' => 'برای ارسال درخواست آشنایی، عضویت فعال لازم است. دوره آزمایشی شما تمام شده است؛ از صفحه «عضویت» بسته را تهیه کنید.',
            'membership_accept' => 'برای پذیرش درخواست، عضویت فعال لازم است. از صفحه «عضویت» بسته را تهیه کنید؛ درخواست تا پیش از انقضا منتظر می‌ماند.',
            'profile_incomplete' => 'برای ارسال درخواست، ابتدا پروفایل خود را کامل کنید.',
            'questionnaire' => 'برای ارسال درخواست آشنایی، ابتدا پرسش‌های الزامی «پرسشنامهٔ پایه» را پاسخ دهید.',
            'no_credit' => 'اعتبار معرفی شما تمام شده است. ارسال هر درخواست یک اعتبار لازم دارد.',
            'no_credit_accept' => 'برای پذیرش این درخواست یک اعتبار معرفی لازم است و اعتبار شما تمام شده است. از صفحه «اعتبار من» راه‌های دریافت اعتبار را ببینید؛ درخواست تا پیش از انقضا منتظر می‌ماند.',
            'not_eligible' => 'امکان ارسال درخواست به این عضو وجود ندارد.',
            'active_exists' => 'میان شما و این عضو یک درخواست فعال یا آشنایی پذیرفته‌شده وجود دارد.',
            'cooldown' => 'این عضو پیش‌تر درخواست شما را نپذیرفته است. تا '.($this->context['days'] ?? '').' روز دیگر امکان ارسال دوباره نیست.',
            'pending_limit' => 'تعداد درخواست‌های بی‌پاسخ شما به سقف رسیده است. منتظر پاسخ‌ها بمانید یا یکی را لغو کنید.',
            'daily_limit' => 'سقف ارسال درخواست امروز پر شده است. فردا دوباره تلاش کنید.',
            'weekly_limit' => 'سقف ارسال درخواست این هفته پر شده است.',
            'not_pending' => 'این درخواست دیگر در انتظار پاسخ نیست.',
            'expired' => 'مهلت پاسخ به این درخواست تمام شده است.',
            'not_allowed' => 'این کار برای این درخواست مجاز نیست.',
            'inactive' => 'حساب شما فعال نیست.',
            'restricted' => 'امکان ارسال و پذیرش درخواست آشنایی برای حساب شما فعلاً محدود شده است.',
            default => 'درخواست قابل انجام نیست.',
        };
    }
}
