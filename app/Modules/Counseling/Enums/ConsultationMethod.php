<?php

namespace App\Modules\Counseling\Enums;

enum ConsultationMethod: string
{
    case InPerson = 'in_person';
    case Online = 'online';

    public function label(): string
    {
        return match ($this) {
            self::InPerson => 'حضوری',
            self::Online => 'آنلاین',
        };
    }

    public function icon(): string
    {
        return $this === self::InPerson ? 'map-pin' : 'device';
    }

    /** Methods the admin has switched on (Settings → مشاوره). */
    public static function offered(): array
    {
        return array_values(array_filter(self::cases(), fn (self $m) => (bool) setting($m === self::InPerson ? 'counseling.in_person_enabled' : 'counseling.online_enabled')));
    }
}
