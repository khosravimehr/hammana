<?php

namespace App\Modules\Questionnaires\Services;

use App\Models\User;
use App\Modules\Questionnaires\Enums\Sensitivity;
use App\Modules\Questionnaires\Models\MemberSensitiveConsent;
use App\Modules\Questionnaires\Models\QuestionnaireDomain;
use App\Modules\Questionnaires\Models\QuestionVersion;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Consent before answering sensitive domains (values and beliefs, culture, health).
 * Revoking deletes that domain's answers and their history.
 */
class ConsentService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** Answering this question version needs consent: it, or its domain, is sensitive. */
    public function required(QuestionVersion $version): bool
    {
        $domainId = DB::table('questions')->where('id', $version->question_id)->value('questionnaire_domain_id');
        if ($domainId === null) {
            return false;
        }

        return $version->sensitivity === Sensitivity::High
            || DB::table('questionnaire_domains')->where('id', $domainId)->value('default_sensitivity') === Sensitivity::High->value;
    }

    public function domainNeedsConsent(QuestionnaireDomain $domain): bool
    {
        return $domain->default_sensitivity === Sensitivity::High;
    }

    public function has(User $user, ?int $domainId): bool
    {
        return $domainId !== null && MemberSensitiveConsent::where(['user_id' => $user->id, 'questionnaire_domain_id' => $domainId])->whereNull('revoked_at')->exists();
    }

    public function grant(User $user, QuestionnaireDomain $domain): void
    {
        if ($this->has($user, $domain->id)) {
            return;
        }
        MemberSensitiveConsent::create(['user_id' => $user->id, 'questionnaire_domain_id' => $domain->id, 'consented_at' => now()]);
        $this->audit->log('questionnaire.sensitive_consent', $user, ['domain' => $domain->key], $user);
    }

    /** @return int answers deleted */
    public function revoke(User $user, QuestionnaireDomain $domain, AnswerStore $answers): int
    {
        MemberSensitiveConsent::where(['user_id' => $user->id, 'questionnaire_domain_id' => $domain->id])->whereNull('revoked_at')->update(['revoked_at' => now()]);
        $questionIds = DB::table('questions')->where('questionnaire_domain_id', $domain->id)->pluck('id')->all();
        $deleted = $answers->eraseQuestions($user, $questionIds);
        $this->audit->log('questionnaire.sensitive_consent_revoked', $user, ['domain' => $domain->key, 'answers_deleted' => $deleted], $user);

        return $deleted;
    }
}
