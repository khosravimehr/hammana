<?php

namespace App\Modules\Counseling\Enums;

/** A user's role inside one counseling center (counseling_center_users). */
enum CenterRole: string
{
    case Owner = 'owner';
    case Manager = 'manager';
    case Staff = 'staff';

    public function label(): string
    {
        return match ($this) {
            self::Owner => 'مالک / نماینده',
            self::Manager => 'مدیر',
            self::Staff => 'کارمند پذیرش',
        };
    }

    /** Application, documents, counselors' professional data and case data. */
    public function managesCenter(): bool
    {
        return $this !== self::Staff;
    }

    public function managesTeam(): bool
    {
        return $this === self::Owner;
    }
}
