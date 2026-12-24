<?php

namespace App\Modules\Matching\Assessment;

use App\Modules\Questionnaires\Enums\MatchStrategy;
use App\Modules\Questionnaires\Enums\VersionStatus;
use App\Modules\Questionnaires\Models\QuestionCondition;
use App\Modules\Questionnaires\Models\QuestionnaireDomain;
use App\Modules\Questionnaires\Models\QuestionnaireVersionItem;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Builds and caches the current Ruleset. The cache key is its hash, so publishing anything changes it. */
class RulesetRepository
{
    /** Bump when the scoring code changes meaning (docs/COMPATIBILITY-DESIGN.md §5.7). */
    public const SCORING_VERSION = '2.0';

    private ?Ruleset $current = null;

    private ?string $currentHash = null;

    public function current(): Ruleset
    {
        $hash = $this->hash();
        if ($this->current !== null && $this->currentHash === $hash) {
            return $this->current;
        }

        $data = Cache::rememberForever('compat:ruleset:'.$hash, fn () => $this->compile($hash)->toArray());
        $this->currentHash = $hash;

        return $this->current = Ruleset::fromArray($data);
    }

    public function forget(): void
    {
        $this->current = null;
        $this->currentHash = null;
    }

    /** Published version ids of offered questionnaires + domain settings + thresholds + scoring version. */
    public function hash(): string
    {
        $versions = $this->publishedVersionIds();
        $domains = DB::table('questionnaire_domains')->orderBy('id')
            ->get(['id', 'weight', 'min_coverage_pct', 'min_comparable', 'hard_constraints_allowed', 'is_active'])
            ->map(fn ($d) => implode(':', [$d->id, (float) $d->weight, $d->min_coverage_pct, $d->min_comparable, (int) $d->hard_constraints_allowed, (int) $d->is_active]))
            ->join(',');

        return sha1(implode('|', [
            self::SCORING_VERSION, implode(',', $versions), $domains,
            (int) setting('compatibility.min_valid_domains'), (int) setting('compatibility.min_weight_share_pct'),
        ]));
    }

    /** @return list<int> */
    private function publishedVersionIds(): array
    {
        return DB::table('questionnaire_versions as v')
            ->join('questionnaires as q', 'q.id', '=', 'v.questionnaire_id')
            ->where('q.is_active', true)->where('v.status', VersionStatus::Published->value)
            ->orderBy('v.id')->pluck('v.id')->map(fn ($id) => (int) $id)->all();
    }

    private function compile(string $hash): Ruleset
    {
        $domains = [];
        foreach (QuestionnaireDomain::where('is_active', true)->ordered()->get() as $d) {
            $domains[$d->id] = [
                'id' => $d->id, 'key' => $d->key, 'title' => $d->title, 'weight' => (float) $d->weight,
                'min_coverage' => $d->min_coverage_pct, 'min_comparable' => $d->min_comparable, 'hard_allowed' => $d->hard_constraints_allowed,
            ];
        }

        $versionIds = $this->publishedVersionIds();
        $items = QuestionnaireVersionItem::with(['questionVersion.question', 'questionVersion.options', 'questionVersion.rules'])
            ->whereIn('questionnaire_version_id', $versionIds)->orderBy('questionnaire_version_id')->orderBy('sort_order')->orderBy('id')->get();
        $conditions = QuestionCondition::whereIn('questionnaire_version_id', $versionIds)->orderBy('group_no')->orderBy('id')->get()
            ->groupBy(fn ($c) => $c->questionnaire_version_id.':'.$c->question_version_id);

        $questions = [];
        foreach ($items as $item) {
            $v = $item->questionVersion;
            $question = $v->question;
            $domainId = $question->questionnaire_domain_id !== null && isset($domains[$question->questionnaire_domain_id]) ? (int) $question->questionnaire_domain_id : null;

            $ordinals = [];
            foreach ($v->options as $i => $option) {
                $ordinals[$option->value] = $option->ordinal ?? $i;
            }

            $rules = $v->rules->map(fn ($r) => [
                'strategy' => $r->strategy->value, 'method' => $r->method->value, 'left' => $r->left_facet, 'right' => $r->right_facet,
                'right_key' => $r->right_question_key, 'params' => $r->params ?? [], 'combine' => $r->combine, 'share' => (float) $r->share,
            ])->all();

            $groups = [];
            foreach ($conditions->get($item->questionnaire_version_id.':'.$v->id, collect()) as $c) {
                $groups[$c->group_no][] = ['key' => $c->depends_on_question_key, 'facet' => $c->facet, 'operator' => $c->operator, 'value' => $c->value];
            }

            $hasConstraint = collect($rules)->contains(fn ($r) => $r['strategy'] === MatchStrategy::Constraint->value);

            $questions[$question->key] = [
                'id' => $question->id, 'version_id' => $v->id, 'schema_hash' => $v->answer_schema_hash, 'domain' => $domainId,
                'weight' => max(1, (int) $v->weight), 'default_importance' => max(1, min(3, (int) $v->default_importance)),
                'dealbreaker' => $v->dealbreaker_allowed && $hasConstraint && $domainId !== null && $domains[$domainId]['hard_allowed'],
                'strategy' => $v->matching_strategy->value,
                'scored' => $v->affects_score && $rules !== [] && $domainId !== null,
                'type' => $v->type->value, 'primary' => $v->primary_facet, 'facets' => $v->facets, 'topic' => $v->topic ?: $v->title,
                'min' => $v->min, 'max' => $v->max, 'ordinals' => $ordinals, 'rules' => $rules, 'conditions' => array_values($groups),
            ];
        }

        return new Ruleset(
            $hash, self::SCORING_VERSION, $domains, $questions,
            (int) setting('compatibility.min_valid_domains'), (int) setting('compatibility.min_weight_share_pct') / 100,
        );
    }
}
