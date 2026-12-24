<?php

namespace Database\Seeders;

use App\Modules\Counseling\Models\CounselingDocumentType;
use Illuminate\Database\Seeder;

/**
 * Starter list of required documents for centers and counselors. Added only when the list is
 * empty; administrators then edit it in /admin/counseling → «مدارک لازم».
 */
class CounselingDocumentTypesSeeder extends Seeder
{
    public function run(): void
    {
        if (CounselingDocumentType::exists()) {
            return;
        }

        $types = [
            ['center', 'پروانه فعالیت مرکز', 'تصویر خوانای پروانه یا مجوز معتبر از مرجع صادرکننده (سازمان نظام روان‌شناسی، بهزیستی و…).', true],
            ['center', 'مدرک هویتی نماینده مرکز', 'کارت ملی یا شناسنامه نماینده‌ای که درخواست را ثبت می‌کند.', true],
            ['center', 'تصویر تابلو یا محل مرکز', 'برای اطمینان از نشانی ثبت‌شده (اختیاری).', false],
            ['counselor', 'پروانه اشتغال / کارت نظام', 'پروانه معتبر اشتغال به کار مشاوره یا کارت عضویت در سازمان نظام.', true],
            ['counselor', 'آخرین مدرک تحصیلی', 'دانشنامه یا گواهی موقت آخرین مدرک تحصیلی مرتبط.', true],
            ['counselor', 'گواهی دوره‌های تخصصی', 'دوره‌های مشاوره پیش از ازدواج، زوج‌درمانی و… (اختیاری).', false],
        ];
        foreach ($types as $i => [$appliesTo, $title, $description, $required]) {
            CounselingDocumentType::create([
                'applies_to' => $appliesTo, 'title' => $title, 'description' => $description,
                'is_required' => $required, 'is_active' => true, 'sort_order' => $i,
            ]);
        }
    }
}
