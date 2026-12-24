<?php

namespace App\Modules\Members\Enums;

enum AttributeType: string
{
    case Text = 'text';
    case Textarea = 'textarea';
    case Number = 'number';
    case Select = 'select';
    case Multiselect = 'multiselect';
    case Boolean = 'boolean';

    public function label(): string
    {
        return match ($this) {
            self::Text => 'متن کوتاه',
            self::Textarea => 'متن بلند',
            self::Number => 'عدد',
            self::Select => 'انتخاب یک گزینه',
            self::Multiselect => 'انتخاب چند گزینه',
            self::Boolean => 'بله / خیر',
        };
    }

    public function hasOptions(): bool
    {
        return $this === self::Select || $this === self::Multiselect;
    }
}
