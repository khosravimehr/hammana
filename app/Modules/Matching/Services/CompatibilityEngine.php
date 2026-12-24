<?php

namespace App\Modules\Matching\Services;

use App\Modules\Matching\Enums\Comparison;
use App\Modules\Matching\Enums\RuleKind;
use App\Modules\Matching\Models\MatchingRule;
use App\Modules\Matching\Support\MatchProfile;
use Illuminate\Support\Collection;

/**
 * Deterministic compatibility. Each rule runs in both directions (A's preference
 * against B, and B's preference against A):
 * - mandatory rules must not fail in either direction (unknown data does not fail);
 * - weighted rules add weight × score; the pair score is the weighted mean over all
 *   rules with data on both sides, as 0–100, or null when no rule could be evaluated.
 * The score is internal; members only see a band and plain-language factors.
 */
class CompatibilityEngine
{
    /**
     * Rules as plain arrays, read once: the pair loop runs rules × 2 × candidates times,
     * and Eloquent attribute access (enum casts) dominated discovery time (docs/PERFORMANCE.md).
     *
     * @param  iterable<MatchingRule>  $rules
     * @return list<array{id: int, left: string, right: string, mandatory: bool, comparison: Comparison, weight: int, tolerance: int}>
     */
    public function compile(iterable $rules): array
    {
        $compiled = [];
        foreach ($rules as $rule) {
            $compiled[] = [
                'id' => (int) $rule->id,
                'left' => (string) $rule->left_source,
                'right' => (string) $rule->right_source,
                'mandatory' => $rule->kind === RuleKind::Mandatory,
                'comparison' => $rule->comparison,
                'weight' => (int) $rule->weight,
                'tolerance' => max(1, (int) $rule->tolerance),
            ];
        }

        return $compiled;
    }

    /**
     * @param  Collection<int, MatchingRule>|list<array>  $rules  active rules, or compile()d rules
     * @return array{score: ?int, mandatory_ok: bool, factors: list<array{rule: int, s: float, w: int}>}
     */
    public function pair(Collection|array $rules, MatchProfile $a, MatchProfile $b): array
    {
        $rules = is_array($rules) ? $rules : $this->compile($rules);
        $mandatoryOk = true;
        $sum = 0.0;
        $weights = 0;
        $factors = [];

        foreach ($rules as $rule) {
            foreach ([[$a, $b], [$b, $a]] as [$viewer, $candidate]) {
                $s = $this->score($rule['comparison'], $rule['tolerance'], $viewer->get($rule['left']), $candidate->get($rule['right']));

                if ($s === null) {
                    continue; // missing data on one side: neither counts nor fails
                }

                if ($rule['mandatory']) {
                    $mandatoryOk = $mandatoryOk && $s > 0.0;

                    continue;
                }

                $sum += $rule['weight'] * $s;
                $weights += $rule['weight'];
                $factors[$rule['id']] = [
                    'rule' => $rule['id'],
                    // Keep the weaker direction: a factor is strong only if it holds both ways.
                    's' => round(min($s, $factors[$rule['id']]['s'] ?? 1.0), 2),
                    'w' => $rule['weight'],
                ];
            }
        }

        return [
            'score' => $weights > 0 ? (int) round(100 * $sum / $weights) : null,
            'mandatory_ok' => $mandatoryOk,
            'factors' => array_values($factors),
        ];
    }

    /** Score 0..1, or null when either side has no value. */
    public function compare(MatchingRule $rule, mixed $left, mixed $right): ?float
    {
        return $this->score($rule->comparison, max(1, (int) $rule->tolerance), $left, $right);
    }

    private function score(Comparison $comparison, int $tolerance, mixed $left, mixed $right): ?float
    {
        if ($this->blank($left) || $this->blank($right)) {
            return null;
        }

        return match ($comparison) {
            Comparison::Equal => $this->set($left) === $this->set($right) ? 1.0 : 0.0,
            Comparison::Overlap => $this->jaccard($this->set($left), $this->set($right)),
            Comparison::InSet => array_intersect($this->set($right), $this->set($left)) !== [] ? 1.0 : 0.0,
            Comparison::InRange => $this->inRange($left, $right),
            Comparison::Near => $this->near($left, $right, $tolerance),
        };
    }

    private function blank(mixed $v): bool
    {
        return $v === null || $v === '' || $v === [];
    }

    /** @return list<string> sorted string set */
    private function set(mixed $v): array
    {
        $items = array_map(fn ($x) => is_bool($x) ? ($x ? '1' : '0') : (string) $x, is_array($v) && ! isset($v['min']) ? $v : [$v]);
        $items = array_values(array_unique($items));
        sort($items);

        return $items;
    }

    private function jaccard(array $a, array $b): float
    {
        $union = count(array_unique([...$a, ...$b]));

        return $union === 0 ? 0.0 : count(array_intersect($a, $b)) / $union;
    }

    private function inRange(mixed $range, mixed $value): ?float
    {
        if (! is_array($range) || ! isset($range['min'], $range['max']) || ! is_numeric($value)) {
            return null;
        }

        return $value >= $range['min'] && $value <= $range['max'] ? 1.0 : 0.0;
    }

    private function near(mixed $a, mixed $b, int $tolerance): ?float
    {
        if (! is_numeric($a) || ! is_numeric($b)) {
            return null;
        }
        $d = abs($a - $b);

        // Within tolerance: 1 → 0.5 linearly; beyond tolerance: 0 (and a mandatory "near" fails).
        return $d > $tolerance ? 0.0 : round(1 - 0.5 * $d / $tolerance, 2);
    }
}
