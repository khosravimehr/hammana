<?php

namespace App\Modules\Questionnaires\Services;

use App\Models\User;
use App\Modules\Questionnaires\Models\MemberAnswer;
use App\Modules\Questionnaires\Models\MemberQuestionnaireProgress;
use App\Modules\Questionnaires\Models\QuestionnaireVersion;
use App\Modules\Questionnaires\Support\ConditionEvaluator;
use Illuminate\Support\Collection;

/**
 * Per-questionnaire progress: visible questions (conditions applied to the member's own
 * answers), answered ones ("undecided" and "prefer not to answer" count as answered), and
 * required ones. A questionnaire is complete when every visible question has an answer, or
 * when the member finishes it with all required questions answered.
 */
class ProgressService
{
    public function __construct(private readonly MemberBank $bank) {}

    public function refresh(User $user, QuestionnaireVersion $version, ?array $answers = null, bool $finished = false, ?MemberQuestionnaireProgress $existing = null): MemberQuestionnaireProgress
    {
        $answers ??= $this->bank->answers($user);
        $visible = $answered = $required = $requiredAnswered = 0;
        $last = null;

        foreach ($this->bank->items($version) as $item) {
            $key = $item['key'];
            if (! ConditionEvaluator::visible($item['conditions'], array_map(fn ($a) => $a['payload'], $answers))) {
                continue;
            }
            $visible++;
            $done = isset($answers[$key]) && ! $answers[$key]['needs_reconfirmation'] && $answers[$key]['complete'];
            $answered += (int) $done;
            if ($item['required']) {
                $required++;
                $requiredAnswered += (int) $done;
            }
            if ($done) {
                $last = $key;
            }
        }

        $progress = $existing ?? MemberQuestionnaireProgress::firstOrNew(['user_id' => $user->id, 'questionnaire_version_id' => $version->id]);
        $complete = $visible > 0 && $requiredAnswered === $required && ($answered === $visible || $finished || $progress->completed_at !== null);
        $values = [
            'visible_count' => $visible, 'answered_count' => $answered, 'required_count' => $required, 'required_answered' => $requiredAnswered,
            'skipped_count' => $complete ? $visible - $answered : 0, 'last_question_key' => $last ?? $progress->last_question_key,
            'status' => $complete ? 'completed' : ($answered > 0 ? 'in_progress' : 'not_started'),
            'started_at' => $progress->started_at ?? ($answered > 0 ? now() : null),
            'completed_at' => $complete ? ($progress->completed_at ?? now()) : null,
        ];

        if (! $progress->exists) {
            // Parallel eligibility checks can both see an absent progress row.
            $progress = MemberQuestionnaireProgress::createOrFirst([
                'user_id' => $user->id, 'questionnaire_version_id' => $version->id,
            ], $values);
            if (! $progress->wasRecentlyCreated) {
                // Preserve the winner's completion and timestamps on recomputation.
                return $this->refresh($user, $version, null, $finished, $progress);
            }
        } else {
            $progress->fill($values)->save();
        }

        return $progress;
    }

    /** Recomputes progress for every offered questionnaire (cheap: one answers query). */
    public function refreshAll(User $user): void
    {
        $answers = $this->bank->answers($user);
        $versions = $this->bank->publishedVersions();
        $rows = MemberQuestionnaireProgress::where('user_id', $user->id)->whereIn('questionnaire_version_id', $versions->pluck('id'))->get()->keyBy('questionnaire_version_id');
        foreach ($versions as $version) {
            $this->refresh($user, $version, $answers, existing: $rows[$version->id] ?? new MemberQuestionnaireProgress(['user_id' => $user->id, 'questionnaire_version_id' => $version->id]));
        }
    }

    /** @return Collection<int, MemberQuestionnaireProgress> keyed by questionnaire version id */
    public function forUser(User $user): Collection
    {
        return MemberQuestionnaireProgress::where('user_id', $user->id)->get()->keyBy('questionnaire_version_id');
    }

    /** Required questions of the basic questionnaire are all answered (needed to send requests). */
    public function basicComplete(User $user): bool
    {
        $basic = $this->bank->basicVersion();
        if ($basic === null) {
            return true;
        }
        $progress = $this->refresh($user, $basic);

        return $progress->required_answered >= $progress->required_count;
    }

    public static function answerIsComplete(MemberAnswer $answer): bool
    {
        return $answer->hasValue() || ($answer->payload['undecided'] ?? false) || ($answer->payload['declined'] ?? false);
    }
}
