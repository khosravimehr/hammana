<?php

namespace App\Modules\Questionnaires\Services;

use App\Modules\Questionnaires\Enums\Facet;
use App\Modules\Questionnaires\Enums\Sensitivity;
use App\Modules\Questionnaires\Enums\Visibility;
use App\Modules\Questionnaires\Models\MemberAnswer;

/**
 * Which of a member's answers another person may see, as [question, answer] text pairs.
 * Sensitive (high) answers are never shown to anyone; private answers are never shown.
 *   profile     visibility "public" only (other members browsing)
 *   shared      answers the owner chose to share, plus public ones (accepted introductions)
 *   consented   everything not private or sensitive (counselor or family member the owner
 *               granted the questionnaire section to)
 */
class AnswerPresenter
{
    /** @return list<array{0: string, 1: string}> */
    public function visibleTo(int $ownerId, string $audience): array
    {
        $rows = MemberAnswer::with(['questionVersion.options', 'question.domain'])
            ->where('user_id', $ownerId)->where('needs_reconfirmation', false)
            ->whereHas('question', fn ($q) => $q->where('is_active', true))
            ->get();

        return $rows->filter(function (MemberAnswer $a) use ($audience) {
            $v = $a->questionVersion;
            if ($v === null || $v->sensitivity === Sensitivity::High || $v->visibility === Visibility::Private || ! $a->hasValue()) {
                return false;
            }

            return match ($audience) {
                'profile' => $v->visibility === Visibility::Public,
                'shared' => $v->visibility === Visibility::Public || ($v->visibility === Visibility::Shareable && $a->shared),
                'consented' => true,
                default => false,
            };
        })
            ->sortBy(fn (MemberAnswer $a) => [$a->question->domain?->sort_order ?? 0, $a->question_id])
            ->map(function (MemberAnswer $a) {
                $v = $a->questionVersion;
                $facet = Facet::from($v->primary_facet);

                return [$v->title, $v->display($a->facet($facet), $facet)];
            })->values()->all();
    }
}
