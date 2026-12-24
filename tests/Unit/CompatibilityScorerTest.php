<?php

namespace Tests\Unit;

use App\Modules\Matching\Assessment\CompatibilityScorer;
use App\Modules\Matching\Assessment\Ruleset;
use PHPUnit\Framework\TestCase;

/**
 * The scoring engine (docs/COMPATIBILITY-DESIGN.md §5) on small hand-built rulesets, so every
 * number can be checked by hand. No database: the scorer is a pure function.
 */
class CompatibilityScorerTest extends TestCase
{
    private CompatibilityScorer $scorer;

    protected function setUp(): void
    {
        $this->scorer = new CompatibilityScorer;
    }

    private function q(int $domain, array $rules, array $extra = []): array
    {
        return $extra + [
            'id' => crc32(json_encode($rules)) % 100000, 'version_id' => 1, 'schema_hash' => 'h', 'domain' => $domain, 'weight' => 2,
            'default_importance' => 2, 'dealbreaker' => false, 'strategy' => $rules[0]['strategy'] ?? 'none', 'scored' => true,
            'type' => 'single', 'primary' => 'self', 'facets' => ['self'], 'topic' => 't', 'min' => null, 'max' => null, 'ordinals' => [],
            'rules' => $rules, 'conditions' => [],
        ];
    }

    private function rule(string $strategy, string $method, array $params = [], array $extra = []): array
    {
        return $extra + ['strategy' => $strategy, 'method' => $method, 'left' => 'self', 'right' => 'self', 'right_key' => null, 'params' => $params, 'combine' => $strategy === 'constraint' ? 'min' : 'mean', 'share' => 1.0];
    }

    /** @param array<string, array> $questions */
    private function ruleset(array $questions, int $minValidDomains = 1, float $share = 0.5, array $domains = []): Ruleset
    {
        $domains = $domains ?: [
            1 => ['id' => 1, 'key' => 'a', 'title' => 'A', 'weight' => 1.0, 'min_coverage' => 50, 'min_comparable' => 1, 'hard_allowed' => true],
            2 => ['id' => 2, 'key' => 'b', 'title' => 'B', 'weight' => 1.0, 'min_coverage' => 50, 'min_comparable' => 1, 'hard_allowed' => true],
        ];

        return new Ruleset('hash', '2.0', $domains, $questions, $minValidDomains, $share);
    }

    /**
     * @param  array<string, array>  $answers  key => compact facets
     * @param  list<string>  $hidden  questions whose display conditions did not hold for this member
     */
    private function vector(array $answers, array $hidden = []): array
    {
        return ['hidden' => array_fill_keys($hidden, true), 'answers' => $answers];
    }

    public function test_similarity_on_an_ordered_scale(): void
    {
        $r = $this->ruleset(['s' => $this->q(1, [$this->rule('similarity', 'ordinal', ['tolerance' => 0])], ['type' => 'scale', 'min' => 1, 'max' => 5])]);

        $this->assertSame(100, $this->scorer->score($this->vector(['s' => ['s' => 3]]), $this->vector(['s' => ['s' => 3]]), $r)['score']);
        // Distance 2 on a range of 4: 1 − 2/4 = 0.5.
        $this->assertSame(50, $this->scorer->score($this->vector(['s' => ['s' => 1]]), $this->vector(['s' => ['s' => 3]]), $r)['score']);
        $this->assertSame(0, $this->scorer->score($this->vector(['s' => ['s' => 1]]), $this->vector(['s' => ['s' => 5]]), $r)['score']);

        $tolerant = $this->ruleset(['s' => $this->q(1, [$this->rule('similarity', 'ordinal', ['tolerance' => 1])], ['type' => 'scale', 'min' => 1, 'max' => 5])]);
        $this->assertSame(100, $this->scorer->score($this->vector(['s' => ['s' => 2]]), $this->vector(['s' => ['s' => 3]]), $tolerant)['score']);
    }

    public function test_complementarity_is_defined_explicitly_and_may_be_asymmetric(): void
    {
        $cells = ['planner|follower' => 1.0, 'follower|planner' => 1.0, 'planner|planner' => 0.6, 'follower|follower' => 0.2];
        $r = $this->ruleset(['p' => $this->q(1, [$this->rule('complementarity', 'matrix', ['cells' => $cells, 'symmetric' => false])])]);

        $this->assertSame(100, $this->scorer->score($this->vector(['p' => ['s' => 'planner']]), $this->vector(['p' => ['s' => 'follower']]), $r)['score']);
        $this->assertSame(20, $this->scorer->score($this->vector(['p' => ['s' => 'follower']]), $this->vector(['p' => ['s' => 'follower']]), $r)['score']);
        $result = $this->scorer->score($this->vector(['p' => ['s' => 'planner']]), $this->vector(['p' => ['s' => 'follower']]), $r);
        $this->assertSame('complementary', $result['items'][0]['kind'], 'Different answers that fit are reported as complementary, not similar.');

        // Opposite answers are not assumed compatible: an unlisted pair scores the default 0.
        $this->assertSame(0, $this->scorer->score($this->vector(['p' => ['s' => 'planner']]), $this->vector(['p' => ['s' => 'other']]), $r)['score']);
    }

    public function test_cross_question_complementarity_compares_receiving_with_giving(): void
    {
        $r = $this->ruleset([
            'receive' => $this->q(1, [$this->rule('complementarity', 'jaccard', [], ['right_key' => 'give'])], ['type' => 'multiple']),
            'give' => $this->q(1, [], ['type' => 'multiple', 'scored' => false]),
        ]);
        $a = $this->vector(['receive' => ['s' => ['words', 'time']], 'give' => ['s' => ['gifts']]]);
        $b = $this->vector(['receive' => ['s' => ['gifts']], 'give' => ['s' => ['words', 'time']]]);

        // A receives what B gives (1.0) and B receives what A gives (1.0).
        $this->assertSame(100, $this->scorer->score($a, $b, $r)['score']);
    }

    public function test_constraint_matching_checks_each_expectation_against_the_others_reality(): void
    {
        $r = $this->ruleset(['kids' => $this->q(2, [$this->rule('constraint', 'contains', [], ['left' => 'expectation'])], ['facets' => ['self', 'expectation', 'importance', 'flexibility']])]);
        $yes = ['s' => 'yes', 'e' => ['yes', 'maybe']];
        $maybe = ['s' => 'maybe', 'e' => ['yes', 'maybe', 'no']];
        $no = ['s' => 'no', 'e' => ['no']];

        $this->assertSame(100, $this->scorer->score($this->vector(['kids' => $yes]), $this->vector(['kids' => $maybe]), $r)['score']);
        // Constraints combine with min: one unmet expectation fails the question.
        $this->assertSame(0, $this->scorer->score($this->vector(['kids' => $yes]), $this->vector(['kids' => $no]), $r)['score']);

        // Flexibility softens a shortfall (0.30 at "زیاد"), on the holder's own direction only.
        $flexible = $yes + ['f' => 2];
        $soft = $this->scorer->score($this->vector(['kids' => $flexible]), $this->vector(['kids' => $no + ['f' => 2]]), $r);
        $this->assertSame(30, $soft['score']);
    }

    public function test_deal_breakers_need_importance_four_and_never_fail_on_missing_data(): void
    {
        $kids = $this->q(2, [$this->rule('constraint', 'contains', [], ['left' => 'expectation'])], ['dealbreaker' => true, 'facets' => ['self', 'expectation', 'importance', 'undecided']]);
        $other = $this->q(1, [$this->rule('similarity', 'matrix')]);
        $r = $this->ruleset(['kids' => $kids, 'other' => $other]);
        $holder = ['s' => 'yes', 'e' => ['yes'], 'i' => 4];

        $hard = $this->scorer->score($this->vector(['kids' => $holder, 'other' => ['s' => 'x']]), $this->vector(['kids' => ['s' => 'no', 'e' => ['no']], 'other' => ['s' => 'x']]), $r);
        $this->assertSame('hard_incompatible', $hard['status']);
        $this->assertSame([['holder' => 'a', 'key' => 'kids', 'outcome' => 'hard_incompatible']], $hard['deal_breakers']);

        // The same mismatch at importance 3 is a difference to discuss, not an exclusion.
        $important = $this->scorer->score($this->vector(['kids' => ['s' => 'yes', 'e' => ['yes'], 'i' => 3], 'other' => ['s' => 'x']]), $this->vector(['kids' => ['s' => 'no', 'e' => ['no']], 'other' => ['s' => 'x']]), $r);
        $this->assertNotSame('hard_incompatible', $important['status']);
        $this->assertContains('discuss', array_column($important['items'], 'kind'));

        // Missing, undecided or declined: insufficient information, never a rejection.
        foreach ([[], ['u' => true], ['d' => true]] as $answer) {
            $result = $this->scorer->score($this->vector(['kids' => $holder, 'other' => ['s' => 'x']]), $this->vector(['kids' => $answer, 'other' => ['s' => 'x']]), $r);
            $this->assertNotSame('hard_incompatible', $result['status']);
            $this->assertSame('insufficient', $result['deal_breakers'][0]['outcome']);
        }

        // A question that does not allow deal breakers ignores importance 4.
        $plain = $this->ruleset(['kids' => ['dealbreaker' => false] + $kids, 'other' => $other]);
        $this->assertSame([], $this->scorer->score($this->vector(['kids' => $holder]), $this->vector(['kids' => ['s' => 'no']]), $plain)['deal_breakers']);
    }

    public function test_missing_answers_never_count_as_matches(): void
    {
        $r = $this->ruleset(['x' => $this->q(1, [$this->rule('similarity', 'matrix')]), 'y' => $this->q(1, [$this->rule('similarity', 'matrix')])]);

        $result = $this->scorer->score($this->vector(['x' => ['s' => 'a'], 'y' => ['s' => 'a']]), $this->vector(['x' => ['s' => 'b']]), $r);
        $this->assertSame(0, $result['domains'][1]['score'], 'Only the comparable (mismatching) question counts.');
        $this->assertSame(1, $result['missing']);
        $this->assertSame(1, $result['comparable']);

        // A question only one member was shown (condition) is neither compared nor missing.
        $hidden = $this->scorer->score($this->vector(['x' => ['s' => 'a'], 'y' => ['s' => 'a']]), $this->vector(['x' => ['s' => 'a']], ['y']), $r);
        $this->assertSame(0, $hidden['missing']);
        $this->assertSame(100, $hidden['score']);

        // Answers that need reconfirmation are not values.
        $stale = $this->scorer->score($this->vector(['x' => ['s' => 'a']]), $this->vector(['x' => ['s' => 'a', 'r' => true]]), $r);
        $this->assertNull($stale['score']);
    }

    public function test_insufficient_data_gives_no_overall_score(): void
    {
        $r = $this->ruleset(['x' => $this->q(1, [$this->rule('similarity', 'matrix')]), 'z' => $this->q(2, [$this->rule('similarity', 'matrix')])], minValidDomains: 2);

        $one = $this->scorer->score($this->vector(['x' => ['s' => 'a']]), $this->vector(['x' => ['s' => 'a']]), $r);
        $this->assertSame('insufficient', $one['status']);
        $this->assertNull($one['score']);
        $this->assertSame('valid', $one['domains'][1]['status'], 'Valid domains are still reported.');

        $both = $this->scorer->score($this->vector(['x' => ['s' => 'a'], 'z' => ['s' => 'a']]), $this->vector(['x' => ['s' => 'a'], 'z' => ['s' => 'a']]), $r);
        $this->assertSame('complete', $both['status']);
        $this->assertSame(100, $both['score']);

        // A domain below its coverage threshold is insufficient.
        $strict = $this->ruleset(['x' => $this->q(1, [$this->rule('similarity', 'matrix')]), 'y' => $this->q(1, [$this->rule('similarity', 'matrix')]), 'w' => $this->q(1, [$this->rule('similarity', 'matrix')])], 1, 0.5, [
            1 => ['id' => 1, 'key' => 'a', 'title' => 'A', 'weight' => 1.0, 'min_coverage' => 60, 'min_comparable' => 1, 'hard_allowed' => false],
        ]);
        $thin = $this->scorer->score($this->vector(['x' => ['s' => 'a'], 'y' => ['s' => 'a'], 'w' => ['s' => 'a']]), $this->vector(['x' => ['s' => 'a']]), $strict);
        $this->assertSame('insufficient', $thin['domains'][1]['status']);
        $this->assertSame(33, $thin['domains'][1]['coverage_pct']);
    }

    public function test_domains_with_many_questions_do_not_dominate(): void
    {
        $questions = [];
        $a = $b = [];
        for ($i = 0; $i < 10; $i++) {
            $questions["a{$i}"] = $this->q(1, [$this->rule('similarity', 'matrix')]);
            $a["a{$i}"] = ['s' => 'same'];
            $b["a{$i}"] = ['s' => 'same'];
        }
        $questions['b0'] = $this->q(2, [$this->rule('similarity', 'matrix')]);
        $a['b0'] = ['s' => 'x'];
        $b['b0'] = ['s' => 'y'];

        $result = $this->scorer->score($this->vector($a), $this->vector($b), $this->ruleset($questions, 2));
        $this->assertSame(100, $result['domains'][1]['score']);
        $this->assertSame(0, $result['domains'][2]['score']);
        $this->assertSame(50, $result['score'], 'Ten matching questions in one domain weigh as much as one mismatch in another.');
    }

    public function test_importance_of_whoever_cares_more_weights_the_question(): void
    {
        $r = $this->ruleset(['x' => $this->q(1, [$this->rule('similarity', 'matrix')], ['weight' => 1]), 'y' => $this->q(1, [$this->rule('similarity', 'matrix')], ['weight' => 1])]);
        // x matches, y does not; y is "خیلی مهم" (factor 1.5) for B only, x is "کم‌اهمیت" (0.75) for both.
        $result = $this->scorer->score(
            $this->vector(['x' => ['s' => 'a', 'i' => 1], 'y' => ['s' => 'p', 'i' => 1]]),
            $this->vector(['x' => ['s' => 'a', 'i' => 1], 'y' => ['s' => 'q', 'i' => 3]]),
            $r,
        );
        // (0.75×1 + 1.5×0) / (0.75 + 1.5) = 33.
        $this->assertSame(33, $result['score']);
    }

    public function test_other_methods(): void
    {
        $sum = $this->ruleset(['h' => $this->q(1, [$this->rule('complementarity', 'sum_target', ['target' => 100])], ['type' => 'number'])]);
        $this->assertSame(100, $this->scorer->score($this->vector(['h' => ['s' => 60]]), $this->vector(['h' => ['s' => 40]]), $sum)['score']);
        $this->assertSame(60, $this->scorer->score($this->vector(['h' => ['s' => 70]]), $this->vector(['h' => ['s' => 70]]), $sum)['score']);

        $rank = $this->ruleset(['r' => $this->q(1, [$this->rule('similarity', 'rank')], ['type' => 'ranking'])]);
        $this->assertSame(100, $this->scorer->score($this->vector(['r' => ['s' => ['a', 'b', 'c']]]), $this->vector(['r' => ['s' => ['a', 'b', 'c']]]), $rank)['score']);
        $this->assertSame(0, $this->scorer->score($this->vector(['r' => ['s' => ['a', 'b', 'c', 'd']]]), $this->vector(['r' => ['s' => ['d', 'c', 'b', 'a']]]), $rank)['score']);

        $range = $this->ruleset(['n' => $this->q(1, [$this->rule('constraint', 'contains', [], ['left' => 'expectation'])], ['type' => 'number', 'facets' => ['self', 'expectation']])]);
        $this->assertSame(100, $this->scorer->score($this->vector(['n' => ['s' => 40, 'e' => ['min' => 30, 'max' => 50]]]), $this->vector(['n' => ['s' => 45, 'e' => ['min' => 30, 'max' => 50]]]), $range)['score']);
        $this->assertSame(0, $this->scorer->score($this->vector(['n' => ['s' => 40, 'e' => ['min' => 30, 'max' => 50]]]), $this->vector(['n' => ['s' => 60, 'e' => ['min' => 30, 'max' => 70]]]), $range)['score']);
    }

    public function test_results_are_reproducible_and_order_independent(): void
    {
        $r = $this->ruleset([
            'x' => $this->q(1, [$this->rule('similarity', 'ordinal', ['tolerance' => 1])], ['type' => 'scale', 'min' => 1, 'max' => 5]),
            'k' => $this->q(2, [$this->rule('constraint', 'contains', [], ['left' => 'expectation'])], ['facets' => ['self', 'expectation']]),
        ]);
        $a = $this->vector(['x' => ['s' => 2, 'c' => 2], 'k' => ['s' => 'yes', 'e' => ['yes']]]);
        $b = $this->vector(['k' => ['s' => 'yes', 'e' => ['yes', 'no']], 'x' => ['s' => 5]]);

        $first = $this->scorer->score($a, $b, $r);
        $this->assertSame($first, $this->scorer->score($a, $b, $r));
        $this->assertSame(json_encode($first), json_encode($this->scorer->score($a, ['hidden' => $b['hidden'], 'answers' => array_reverse($b['answers'], true)], $r)));
        $this->assertSame($first['score'], $this->scorer->score($b, $a, $r)['score'], 'The pair score does not depend on who is "A".');
    }
}
