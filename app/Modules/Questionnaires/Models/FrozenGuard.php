<?php

namespace App\Modules\Questionnaires\Models;

use App\Modules\Questionnaires\Enums\VersionStatus;
use Illuminate\Support\Facades\DB;
use LogicException;

/** Model-level guard (MySQL triggers back it up) for content that published versions froze. */
final class FrozenGuard
{
    public static function assertDraft(?int $questionnaireVersionId): void
    {
        if ($questionnaireVersionId === null) {
            return;
        }
        $status = DB::table('questionnaire_versions')->where('id', $questionnaireVersionId)->value('status');
        if ($status !== null && $status !== VersionStatus::Draft->value) {
            throw new LogicException('This questionnaire version is published and cannot be changed.');
        }
    }

    /** A question version is frozen once any non-draft questionnaire version uses it. */
    public static function questionVersionIsFrozen(int $questionVersionId): bool
    {
        return DB::table('questionnaire_version_items as i')
            ->join('questionnaire_versions as v', 'v.id', '=', 'i.questionnaire_version_id')
            ->where('i.question_version_id', $questionVersionId)
            ->where('v.status', '!=', VersionStatus::Draft->value)
            ->exists();
    }

    public static function assertQuestionVersionEditable(?int $questionVersionId): void
    {
        if ($questionVersionId !== null && self::questionVersionIsFrozen($questionVersionId)) {
            throw new LogicException('This question version is used by a published questionnaire; create a new version.');
        }
    }
}
