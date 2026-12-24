<?php

namespace App\Modules\Introductions\Enums;

/**
 * Introduction request states (ARCHITECTURE §8.4):
 *   pending  → accepted | rejected | cancelled (by sender) | expired (no answer) | closed (system/admin)
 *   accepted → withdrawn (a party leaves) | closed (system/admin)
 *   rejected, cancelled, expired, withdrawn, closed are final.
 */
enum IntroductionStatus: string
{
    case Pending = 'pending';
    case Accepted = 'accepted';
    case Rejected = 'rejected';
    case Cancelled = 'cancelled';
    case Expired = 'expired';
    case Withdrawn = 'withdrawn';
    case Closed = 'closed';

    /** @return list<self> */
    public function allowedNext(): array
    {
        return match ($this) {
            self::Pending => [self::Accepted, self::Rejected, self::Cancelled, self::Expired, self::Closed],
            self::Accepted => [self::Withdrawn, self::Closed],
            default => [],
        };
    }

    public function canBecome(self $next): bool
    {
        return in_array($next, $this->allowedNext(), true);
    }

    public function isActive(): bool
    {
        return $this === self::Pending || $this === self::Accepted;
    }

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'در انتظار پاسخ',
            self::Accepted => 'پذیرفته‌شده',
            self::Rejected => 'پذیرفته نشد',
            self::Cancelled => 'لغو شد',
            self::Expired => 'منقضی شد',
            self::Withdrawn => 'پایان یافت',
            self::Closed => 'بسته شد',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Pending => 'warning',
            self::Accepted => 'success',
            self::Rejected => 'danger',
            default => 'neutral',
        };
    }
}
