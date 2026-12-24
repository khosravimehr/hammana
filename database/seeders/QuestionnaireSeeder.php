<?php

namespace Database\Seeders;

use App\Modules\Matching\Models\MatchingRule;
use Database\Seeders\Bank\QuestionBankInstaller;
use Illuminate\Database\Seeder;

/**
 * The question bank (18 domains, 280 questions, the basic questionnaire) and the starter
 * profile-level matching rules. Both only add what is missing, so administrators' changes
 * are never overwritten. Everything is editable in /admin/questionnaires and /admin/matching-rules.
 */
class QuestionnaireSeeder extends Seeder
{
    public function run(QuestionBankInstaller $installer): void
    {
        $installer->install();

        if (! MatchingRule::exists()) {
            $this->rules();
        }
    }

    /**
     * Profile-level rules (eligibility and the basic score). Topics such as children, work and
     * relocation are scored by the multi-dimensional assessment instead.
     */
    private function rules(): void
    {
        $rules = [
            ['سن در بازه مطلوب', 'mandatory', 1, 'in_range', 'question:pref_age_range', 'profile:age', 'سن هر دو نفر در بازه‌ای است که دیگری در نظر دارد.'],
            ['وضعیت تأهل پذیرفتنی', 'mandatory', 1, 'in_set', 'question:pref_marital', 'profile:marital_status', 'وضعیت تأهل هر دو برای دیگری پذیرفتنی است.'],
            ['دخانیات', 'weighted', 4, 'in_set', 'question:pref_smoking', 'attribute:smoking', 'وضعیت دخانیات هر دو برای دیگری پذیرفتنی است.'],
            ['سطح تحصیلات', 'weighted', 3, 'in_set', 'question:pref_education', 'profile:education', 'سطح تحصیلات هر دو با انتظار دیگری هم‌خوان است.'],
            ['پایبندی به باورهای دینی', 'weighted', 3, 'equal', 'attribute:religiosity', 'attribute:religiosity', 'میزان پایبندی به باورهای دینی‌تان نزدیک است.'],
            ['اولویت‌های زندگی', 'weighted', 3, 'equal', 'question:life_priority', 'question:life_priority', 'اولویت اصلی زندگی‌تان در سال‌های پیش رو یکسان است.'],
            ['علایق', 'weighted', 2, 'overlap', 'question:hobbies', 'question:hobbies', 'علایق مشترکی دارید.'],
            ['استان محل زندگی', 'weighted', 2, 'equal', 'profile:province_id', 'profile:province_id', 'در یک استان زندگی می‌کنید.'],
            ['قد در بازه مطلوب', 'weighted', 1, 'in_range', 'question:pref_height_range', 'profile:height_cm', 'قد هر دو در بازه مطلوب دیگری است.'],
        ];

        foreach ($rules as [$name, $kind, $weight, $comparison, $left, $right, $explanation]) {
            MatchingRule::create(compact('name', 'kind', 'weight', 'comparison', 'explanation') + ['left_source' => $left, 'right_source' => $right]);
        }
    }
}
