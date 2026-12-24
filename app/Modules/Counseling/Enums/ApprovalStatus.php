<?php

namespace App\Modules\Counseling\Enums;

/** Lifecycle shared by center applications and counselor applications (independent of each other). */
enum ApprovalStatus: string
{
    case Draft = 'draft';
    case Submitted = 'submitted';
    case UnderReview = 'under_review';
    case NeedsInfo = 'needs_info';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Suspended = 'suspended';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'پیش‌نویس',
            self::Submitted => 'ارسال‌شده',
            self::UnderReview => 'در حال بررسی',
            self::NeedsInfo => 'نیازمند اطلاعات تکمیلی',
            self::Approved => 'تأییدشده',
            self::Rejected => 'ردشده',
            self::Suspended => 'تعلیق‌شده',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Approved => 'success',
            self::Submitted, self::UnderReview => 'brand',
            self::NeedsInfo => 'warning',
            self::Rejected, self::Suspended => 'danger',
            self::Draft => 'neutral',
        };
    }

    /** The applicant may edit and (re)submit. */
    public function isEditable(): bool
    {
        return in_array($this, [self::Draft, self::NeedsInfo, self::Rejected], true);
    }

    /** Waiting in the admins' review queue. */
    public function isPending(): bool
    {
        return in_array($this, [self::Submitted, self::UnderReview], true);
    }
}
