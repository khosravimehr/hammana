<?php

namespace App\Modules\Matching\Assessment;

use App\Models\User;
use App\Modules\Matching\Models\CompatibilityCalculation;
use App\Modules\Questionnaires\Enums\Sensitivity;
use App\Modules\Questionnaires\Enums\Visibility;
use App\Modules\Questionnaires\Models\QuestionVersion;
use Illuminate\Support\Facades\DB;

/**
 * Multi-dimensional compatibility for pairs of members:
 * - summaries(): status, score and hard-incompatibility flags for discovery (cached by the caller);
 * - report(): a stored, versioned calculation with domain results, explanations and deal
 *   breakers, reused while its inputs are unchanged and superseded (kept) when they change;
 * - present(): what a member may see — bands and template sentences, never raw answers.
 */
class AssessmentService
{
    public function __construct(
        private readonly RulesetRepository $rulesets,
        private readonly VectorRepository $vectors,
        private readonly CompatibilityScorer $scorer,
    ) {}

    public function rulesetHash(): string
    {
        return $this->rulesets->current()->hash;
    }

    /**
     * @param  list<int>  $candidateIds
     * @return array<int, array{status: string, score: ?int, hard: bool}>
     */
    public function summaries(int $viewerId, array $candidateIds): array
    {
        if ($candidateIds === []) {
            return [];
        }
        $ruleset = $this->rulesets->current();
        $vectors = $this->vectors->forUsers([$viewerId, ...$candidateIds]);
        $out = [];
        foreach ($candidateIds as $id) {
            $result = $this->scorer->score($vectors[$viewerId], $vectors[$id], $ruleset);
            $out[$id] = ['status' => $result['status'], 'score' => $result['score'], 'hard' => $result['status'] === 'hard_incompatible'];
        }

        return $out;
    }

    /**
     * The member's own readiness for compatibility analysis (see CompatibilityScorer::readiness),
     * with domain titles, in domain order.
     */
    public function readiness(User $user): array
    {
        $ruleset = $this->rulesets->current();
        $result = $this->scorer->readiness($this->vectors->forUser($user->id), $ruleset);
        $domains = [];
        foreach ($ruleset->domains as $id => $meta) {
            if (isset($result['domains'][$id])) {
                $domains[$id] = $result['domains'][$id] + ['title' => $meta['title']];
            }
        }
        $result['domains'] = $domains;

        return $result;
    }

    /** The current stored calculation for a pair, computed (and stored) when its inputs changed. */
    public function report(User $a, User $b): CompatibilityCalculation
    {
        [$low, $high] = $a->id < $b->id ? [$a->id, $b->id] : [$b->id, $a->id];
        $ruleset = $this->rulesets->current();
        $vectors = $this->vectors->forUsers([$low, $high]);
        $signature = sha1(implode('|', [$ruleset->scoringVersion, $ruleset->hash, $vectors[$low]['signature'], $vectors[$high]['signature']]));

        $current = CompatibilityCalculation::where(['user_low_id' => $low, 'user_high_id' => $high])->whereNull('superseded_at')->latest('id')->first();
        if ($current && $current->inputs_signature === $signature) {
            return $current;
        }

        $result = $this->scorer->score($vectors[$low], $vectors[$high], $ruleset);

        return DB::transaction(function () use ($low, $high, $ruleset, $signature, $result, $current) {
            $current?->update(['superseded_at' => now()]);
            $calc = CompatibilityCalculation::create([
                'user_low_id' => $low, 'user_high_id' => $high, 'scoring_version' => $ruleset->scoringVersion,
                'ruleset_hash' => $ruleset->hash, 'inputs_signature' => $signature, 'status' => $result['status'],
                'overall_score' => $result['score'], 'overall_band' => $result['band'], 'confidence' => $result['confidence'],
                'coverage_pct' => $result['coverage_pct'], 'comparable_count' => $result['comparable'], 'missing_count' => $result['missing'],
                'computed_at' => now(),
            ]);
            foreach ($result['domains'] as $domainId => $d) {
                $calc->domains()->create([
                    'questionnaire_domain_id' => $domainId, 'status' => $d['status'], 'score' => $d['score'], 'band' => $d['band'],
                    'coverage_pct' => $d['coverage_pct'], 'comparable_count' => $d['comparable'], 'missing_count' => $d['missing'],
                    'similar_count' => $d['similar'], 'complementary_count' => $d['complementary'], 'discuss_count' => $d['discuss'],
                ]);
            }
            foreach ($result['items'] as $item) {
                $calc->explanations()->create([
                    'questionnaire_domain_id' => $item['domain'], 'question_version_id' => $ruleset->questions[$item['key']]['version_id'],
                    'kind' => $item['kind'], 'severity' => $item['severity'], 'template_key' => $item['kind'],
                ]);
            }
            foreach ($result['deal_breakers'] as $db) {
                $calc->dealBreakers()->create([
                    'holder_user_id' => $db['holder'] === 'a' ? $low : $high,
                    'question_id' => $ruleset->questions[$db['key']]['id'], 'outcome' => $db['outcome'],
                ]);
            }

            return $calc;
        });
    }

    /**
     * What the viewer may see of a calculation.
     *
     * @return array{status: string, band: ?string, band_label: string, tone: string, confidence: string, missing: int,
     *               domains: list<array>, strengths: list<string>, complements: list<string>, discuss: list<string>,
     *               compromise: list<string>, missing_topics: list<string>, deal_breaker_note: ?string}
     */
    public function present(CompatibilityCalculation $calc, User $viewer, int $perKind = 6): array
    {
        $calc->loadMissing(['domains.domain', 'explanations.questionVersion', 'dealBreakers']);
        $domainTitles = $calc->domains->mapWithKeys(fn ($d) => [$d->questionnaire_domain_id => $d->domain->title]);
        $sentences = ['similar' => [], 'complementary' => [], 'discuss' => [], 'compromise' => [], 'missing' => []];

        foreach ($calc->explanations->sortByDesc('severity') as $e) {
            $topic = $this->topic($e->questionVersion, $domainTitles[$e->questionnaire_domain_id] ?? '');
            $sentences[$e->kind][$topic] = match ($e->kind) {
                'similar' => "در موضوع {$topic} دیدگاه‌های نزدیکی دارید.",
                'complementary' => "در {$topic} روش‌هایتان متفاوت اما مکمل یکدیگر است.",
                'discuss' => "{$topic} برای دست‌کم یکی از شما مهم است و دیدگاه‌هایتان فاصلهٔ زیادی دارد؛ پیش از هر تصمیمی درباره‌اش گفت‌وگو کنید.",
                'compromise' => "در {$topic} تفاوت‌هایی دارید که با گفت‌وگو و کمی انعطاف قابل‌حل است.",
                'missing' => "برای {$topic} هنوز اطلاعات کافی نداریم.",
                default => null,
            };
        }

        $note = null;
        $hard = $calc->dealBreakers->where('outcome', 'hard_incompatible');
        if ($hard->isNotEmpty()) {
            $own = $hard->firstWhere('holder_user_id', $viewer->id);
            if ($own) {
                $topic = QuestionVersion::where('question_id', $own->question_id)->latest('version')->value('topic');
                $note = 'یکی از موارد غیرقابل‌مذاکرهٔ شما'.($topic ? " («{$topic}»)" : '').' با پاسخ‌های این عضو هم‌خوان نیست.';
            } else {
                $note = 'در یکی از موضوعات بسیار مهم، دیدگاه‌هایتان با هم فاصلهٔ زیادی دارد؛ پیش از تصمیم درباره‌اش گفت‌وگو کنید.';
            }
        }

        [$label, $tone] = CompatibilityScorer::bandLabel($calc->status === 'insufficient' ? null : $calc->overall_band);

        return [
            'status' => $calc->status, 'band' => $calc->overall_band, 'band_label' => $label, 'tone' => $tone,
            'confidence' => ['high' => 'زیاد', 'medium' => 'متوسط', 'low' => 'کم'][$calc->confidence] ?? 'کم',
            'missing' => $calc->missing_count,
            'domains' => $calc->domains->sortBy(fn ($d) => $d->domain->sort_order)->map(function ($d) {
                [$label, $tone] = CompatibilityScorer::bandLabel($d->status === 'valid' ? $d->band : null);

                return ['title' => $d->domain->title, 'status' => $d->status, 'band_label' => $label, 'tone' => $tone, 'coverage' => $d->coverage_pct];
            })->values()->all(),
            'strengths' => array_slice(array_values($sentences['similar']), 0, $perKind),
            'complements' => array_slice(array_values($sentences['complementary']), 0, $perKind),
            'discuss' => array_slice(array_values($sentences['discuss']), 0, $perKind),
            'compromise' => array_slice(array_values($sentences['compromise']), 0, $perKind),
            'missing_topics' => array_slice(array_values($sentences['missing']), 0, $perKind),
            'deal_breaker_note' => $note,
        ];
    }

    /** Sensitive or private questions are never named: only their domain is. */
    private function topic(?QuestionVersion $v, string $domainTitle): string
    {
        if ($v === null || $v->sensitivity === Sensitivity::High || $v->visibility === Visibility::Private) {
            return "یکی از موضوعات حوزهٔ «{$domainTitle}»";
        }

        return '«'.($v->topic ?: $v->title).'»';
    }
}
