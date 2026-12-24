<?php

namespace App\Modules\Questionnaires\Services;

use App\Models\User;
use App\Modules\Matching\Assessment\VectorRepository;
use App\Modules\Members\Models\MemberProfile;
use App\Modules\Questionnaires\Enums\Visibility;
use App\Modules\Questionnaires\Models\MemberAnswer;
use App\Modules\Questionnaires\Models\MemberAnswerHistory;
use App\Modules\Questionnaires\Models\Question;
use App\Modules\Questionnaires\Models\QuestionVersion;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Stores answers. Every change is one transaction: the previous revision goes to the
 * append-only history, the member's compiled vector is dropped, and the matching stamp
 * moves so cached pair results are recomputed. Answers are encrypted (MemberAnswer casts).
 */
class AnswerStore
{
    public function __construct(
        private readonly VectorRepository $vectors,
        private readonly ProgressService $progress,
        private readonly ConsentService $consents,
    ) {}

    /** Saves a normalised payload (AnswerValidator). A null payload removes the answer. */
    public function save(User $user, QuestionVersion $version, ?array $payload): ?MemberAnswer
    {
        $question = $version->question;
        if ($payload !== null && $this->consents->required($version) && ! $this->consents->has($user, $question->questionnaire_domain_id)) {
            throw new InvalidArgumentException('consent_required');
        }

        $answer = DB::transaction(function () use ($user, $version, $question, $payload) {
            $current = MemberAnswer::where(['user_id' => $user->id, 'question_id' => $question->id])->lockForUpdate()->first();

            if ($payload === null) {
                if ($current) {
                    $this->archive($current, 'removed');
                    $current->delete();
                }

                return null;
            }
            if ($current && $current->payload == $payload && $current->question_version_id === $version->id && ! $current->needs_reconfirmation) {
                return $current;   // nothing changed
            }
            if ($current) {
                $this->archive($current, 'member');
                $current->forceFill([
                    'question_version_id' => $version->id, 'payload' => $payload, 'revision' => $current->revision + 1,
                    'needs_reconfirmation' => false, 'answered_at' => now(),
                    'shared' => $current->shared && $version->visibility === Visibility::Shareable,
                ])->save();

                return $current;
            }

            return MemberAnswer::create([
                'user_id' => $user->id, 'question_id' => $question->id, 'question_version_id' => $version->id,
                'payload' => $payload, 'revision' => 1, 'answered_at' => now(),
            ]);
        });

        $this->changed($user);

        return $answer;
    }

    /** The owner shares (or stops sharing) a shareable answer with accepted introductions. */
    public function setShared(User $user, Question $question, bool $shared): void
    {
        $answer = MemberAnswer::with('questionVersion')->where(['user_id' => $user->id, 'question_id' => $question->id])->firstOrFail();
        if ($shared && $answer->questionVersion->visibility !== Visibility::Shareable) {
            throw new InvalidArgumentException('not_shareable');
        }
        $answer->forceFill(['shared' => $shared])->save();
    }

    /** Deletes every answer (and its history) to the given questions, e.g. when consent is revoked. */
    public function eraseQuestions(User $user, array $questionIds): int
    {
        $count = DB::transaction(function () use ($user, $questionIds) {
            DB::table('member_answer_history')->where('user_id', $user->id)->whereIn('question_id', $questionIds)->delete();

            return DB::table('member_answers')->where('user_id', $user->id)->whereIn('question_id', $questionIds)->delete();
        });
        $this->changed($user);

        return $count;
    }

    private function archive(MemberAnswer $answer, string $source): void
    {
        MemberAnswerHistory::create([
            'member_answer_id' => $source === 'removed' ? null : $answer->id, 'user_id' => $answer->user_id, 'question_id' => $answer->question_id,
            'question_version_id' => $answer->question_version_id, 'revision' => $answer->revision, 'payload' => $answer->payload,
            'answered_at' => $answer->answered_at ?? now(), 'replaced_at' => now(), 'source' => $source,
        ]);
    }

    private function changed(User $user): void
    {
        $this->vectors->forget($user->id);
        MemberProfile::touchMatching($user->id);
        $this->progress->refreshAll($user);
        app(MemberQuestionnaires::class)->forget($user->id);
    }
}
