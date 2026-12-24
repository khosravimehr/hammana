<?php

namespace Database\Seeders;

use App\Modules\Members\Models\ProfileAttribute;
use Illuminate\Database\Seeder;

/**
 * Starter configurable profile fields. Seeded only when the key does not exist yet,
 * so administrators' edits are never overwritten. Option values are stable keys.
 */
class ProfileAttributesSeeder extends Seeder
{
    public function run(): void
    {
        $fields = [
            [
                'key' => 'smoking', 'label' => 'استعمال دخانیات', 'type' => 'select', 'is_required' => true, 'is_filterable' => true, 'sort_order' => 10,
                'options' => [['value' => 'no', 'label' => 'خیر'], ['value' => 'sometimes', 'label' => 'گاهی'], ['value' => 'yes', 'label' => 'بله']],
            ],
            [
                'key' => 'religiosity', 'label' => 'میزان پایبندی به باورهای دینی', 'type' => 'select', 'is_filterable' => true, 'sort_order' => 20,
                'options' => [
                    ['value' => 'high', 'label' => 'زیاد'], ['value' => 'medium', 'label' => 'متوسط'],
                    ['value' => 'low', 'label' => 'کم'], ['value' => 'private', 'label' => 'ترجیح می‌دهم نگویم'],
                ],
            ],
            [
                'key' => 'housing', 'label' => 'وضعیت مسکن', 'type' => 'select', 'sort_order' => 30, 'visible_to_members' => false,
                'help_text' => 'فقط برای بهبود پیشنهادها استفاده می‌شود و به اعضا نمایش داده نمی‌شود.',
                'options' => [
                    ['value' => 'owner', 'label' => 'مالک'], ['value' => 'tenant', 'label' => 'مستأجر'], ['value' => 'family', 'label' => 'با خانواده'],
                ],
            ],
            ['key' => 'has_children', 'label' => 'فرزند از ازدواج قبلی', 'type' => 'boolean', 'sort_order' => 40],
            [
                'key' => 'languages', 'label' => 'زبان‌هایی که صحبت می‌کنید', 'type' => 'multiselect', 'sort_order' => 50,
                'options' => [
                    ['value' => 'fa', 'label' => 'فارسی'], ['value' => 'az', 'label' => 'ترکی'], ['value' => 'ku', 'label' => 'کردی'],
                    ['value' => 'lr', 'label' => 'لری'], ['value' => 'ar', 'label' => 'عربی'], ['value' => 'bal', 'label' => 'بلوچی'],
                    ['value' => 'glk', 'label' => 'گیلکی'], ['value' => 'en', 'label' => 'انگلیسی'],
                ],
            ],
        ];

        foreach ($fields as $field) {
            ProfileAttribute::firstOrCreate(['key' => $field['key']], $field + ['is_active' => true, 'visible_to_members' => true, 'is_required' => false]);
        }
    }
}
