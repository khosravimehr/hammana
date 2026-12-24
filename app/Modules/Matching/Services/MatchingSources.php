<?php

namespace App\Modules\Matching\Services;

use App\Modules\Members\Models\ProfileAttribute;
use App\Modules\Questionnaires\Models\Question;

/** The values matching rules may read, with Persian labels for the admin UI. */
class MatchingSources
{
    public const PROFILE_FIELDS = [
        'profile:age' => 'سن',
        'profile:height_cm' => 'قد',
        'profile:education' => 'تحصیلات',
        'profile:marital_status' => 'وضعیت تأهل',
        'profile:province_id' => 'استان محل زندگی',
        'profile:city_id' => 'شهر محل زندگی',
    ];

    /** @return array<string, array<string, string>> group => [source => label] */
    public function catalog(): array
    {
        return [
            'پروفایل' => self::PROFILE_FIELDS,
            'فیلدهای تکمیلی پروفایل' => ProfileAttribute::orderBy('sort_order')->get()
                ->mapWithKeys(fn ($a) => ['attribute:'.$a->key => $a->label.($a->is_active ? '' : ' (غیرفعال)')])->all(),
            'پرسشنامه' => Question::where('affects_matching', true)->orderBy('id')->get()
                ->mapWithKeys(fn ($q) => ['question:'.$q->key => $q->text.($q->is_active ? '' : ' (غیرفعال)')])->all(),
        ];
    }

    public function label(string $source): string
    {
        foreach ($this->catalog() as $items) {
            if (isset($items[$source])) {
                return $items[$source];
            }
        }

        return $source;
    }

    public function exists(string $source): bool
    {
        return collect($this->catalog())->contains(fn ($items) => array_key_exists($source, $items));
    }
}
