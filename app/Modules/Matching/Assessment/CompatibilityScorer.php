<?php

namespace App\Modules\Matching\Assessment;

/**
 * Multi-dimensional compatibility, version 2.0 (docs/COMPATIBILITY-DESIGN.md §5).
 *
 * Pure and deterministic: the same two vectors and ruleset always give the same result.
 * - A question counts only when both members saw it and both have valid values for every
 *   facet its rules compare. Undecided, declined and "please confirm again" are not values.
 *   Missing answers never count as a match.
 * - Each rule compares A's left facet with B's right facet and B's with A's (combine: mean or
 *   min). The question score is the share-weighted sum of its rules.
 * - Flexibility softens a direction: s + (1 − s) × {0, 0.15, 0.30}; never for a deal breaker.
 * - Weight = question weight × importance factor of whichever member cares more.
 * - Domain score = weighted mean of comparable questions; valid only with enough coverage.
 * - Overall = domain-weighted mean of valid domains, only when enough domains are valid.
 * - Deal breaker: holder marked importance 4 on a question that allows it and the other
 *   member's answer fails the constraint → hard incompatibility. Missing data is never a failure.
 */
final class CompatibilityScorer
{
    public const IMPORTANCE_FACTOR = [1 => 0.75, 2 => 1.0, 3 => 1.5, 4 => 2.0];

    public const FLEXIBILITY_LIFT = [0 => 0.0, 1 => 0.15, 2 => 0.30];

    private const FACET = ['self' => 's', 'preference' => 'p', 'expectation' => 'e'];

    /**
     * @return array{
     *   status: string, score: ?int, band: ?string, confidence: string, coverage_pct: int,
     *   comparable: int, missing: int,
     *   domains: array<int, array{status: string, score: ?int, band: ?string, coverage_pct: int, comparable: int, missing: int, similar: int, complementary: int, discuss: int}>,
     *   items: list<array{key: string, domain: int, kind: string, severity: int, weight: float}>,
     *   deal_breakers: list<array{holder: string, key: string, outcome: string}>
     * }
     */
    public function score(array $a, array $b, Ruleset $ruleset): array
    {
        $domains = [];
        $items = [];
        $dealBreakers = [];
        $confidences = [];

        foreach ($ruleset->questions as $key => $q) {
            if (! $q['scored'] || isset($a['hidden'][$key]) || isset($b['hidden'][$key])) {
                continue;
            }
            $d = $q['domain'];
            $domains[$d] ??= ['num' => 0.0, 'den' => 0.0, 'all' => 0.0, 'comparable' => 0, 'missing' => 0, 'similar' => 0, 'complementary' => 0, 'discuss' => 0];

            // Fast path: neither member answered. Nothing can be compared and no deal breaker
            // applies (that needs the holder's own answer); it only counts as missing.
            if (! isset($a['answers'][$key]) && ! isset($b['answers'][$key])) {
                $weight = $q['weight'] * (self::IMPORTANCE_FACTOR[$q['default_importance']] ?? 1.0);
                $domains[$d]['all'] += $weight;
                $domains[$d]['missing']++;
                if ($q['default_importance'] >= 3) {
                    $items[] = ['key' => $key, 'domain' => $d, 'kind' => 'missing', 'severity' => 1, 'weight' => $weight];
                }

                continue;
            }

            $ansA = $a['answers'][$key] ?? [];
            $ansB = $b['answers'][$key] ?? [];
            $impA = (int) ($ansA['i'] ?? $q['default_importance']);
            $impB = (int) ($ansB['i'] ?? $q['default_importance']);
            $importance = max($impA, $impB);
            $weight = $q['weight'] * (self::IMPORTANCE_FACTOR[$importance] ?? 1.0);
            $domains[$d]['all'] += $weight;

            $result = $this->questionScore($key, $q, $a, $b, $ruleset);

            if ($q['dealbreaker']) {
                foreach (['a' => [$impA, $result['constraint_ab'] ?? null], 'b' => [$impB, $result['constraint_ba'] ?? null]] as $holder => [$imp, $raw]) {
                    if ($imp === 4) {
                        $dealBreakers[] = ['holder' => $holder, 'key' => $key, 'outcome' => match (true) {
                            $raw === null => 'insufficient',
                            $raw <= 0.0 => 'hard_incompatible',
                            default => 'satisfied',
                        }];
                    }
                }
            }

            if ($result['score'] === null) {
                $domains[$d]['missing']++;
                if ($importance >= 3) {
                    $items[] = ['key' => $key, 'domain' => $d, 'kind' => 'missing', 'severity' => 1, 'weight' => $weight];
                }

                continue;
            }

            $s = $result['score'];
            $domains[$d]['num'] += $weight * $s;
            $domains[$d]['den'] += $weight;
            $domains[$d]['comparable']++;
            $confidences[] = (($ansA['c'] ?? 3) + ($ansB['c'] ?? 3)) / 6;

            $kind = match (true) {
                $q['strategy'] === 'complementarity' && $result['differs'] && $s >= 0.65 => 'complementary',
                $s >= 0.8 => 'similar',
                $s < 0.35 && $importance >= 3 => 'discuss',
                $s < 0.65 => 'compromise',
                default => null,
            };
            if ($kind !== null) {
                $items[] = ['key' => $key, 'domain' => $d, 'kind' => $kind, 'severity' => match ($kind) {
                    'discuss' => 3, 'compromise' => 2, default => 1,
                }, 'weight' => $weight];
                $counter = ['similar' => 'similar', 'complementary' => 'complementary', 'discuss' => 'discuss', 'compromise' => 'discuss'][$kind];
                $domains[$d][$counter]++;
            }
        }

        return $this->summarise($domains, $items, $dealBreakers, $confidences, $ruleset);
    }

    /** @return array{score: ?float, differs: bool, constraint_ab: ?float, constraint_ba: ?float} */
    private function questionScore(string $ownKey, array $q, array $a, array $b, Ruleset $ruleset): array
    {
        $total = 0.0;
        $differs = false;
        $constraintAb = $constraintBa = null;
        $comparable = true;

        foreach ($q['rules'] as $rule) {
            $rightKey = $rule['right_key'] ?: null;
            $rightQ = $rightKey ? ($ruleset->questions[$rightKey] ?? null) : $q;
            if ($rightQ === null) {
                return ['score' => null, 'differs' => false, 'constraint_ab' => null, 'constraint_ba' => null];
            }
            $leftA = $this->value($a, $ownKey, $rule['left']);
            $rightB = $this->value($b, $rightKey ?? $ownKey, $rule['right']);
            $leftB = $this->value($b, $ownKey, $rule['left']);
            $rightA = $this->value($a, $rightKey ?? $ownKey, $rule['right']);

            $ab = $leftA === null || $rightB === null ? null : $this->compare($rule, $q, $rightQ, $leftA, $rightB);
            $ba = $leftB === null || $rightA === null ? null : $this->compare($rule, $q, $rightQ, $leftB, $rightA);

            if ($rule['strategy'] === 'constraint') {
                $constraintAb = $ab;
                $constraintBa = $ba;
            }
            if ($ab === null || $ba === null) {
                $comparable = false;

                continue;
            }

            $ansA = $a['answers'][$ownKey] ?? [];
            $ansB = $b['answers'][$ownKey] ?? [];
            $ab = $this->lift($ab, $ansA);
            $ba = $this->lift($ba, $ansB);
            $total += $rule['share'] * ($rule['combine'] === 'min' ? min($ab, $ba) : ($ab + $ba) / 2);
            $differs = $differs || $leftA != $leftB;
        }

        return [
            'score' => $comparable && $q['rules'] !== [] ? round(min(1.0, max(0.0, $total)), 4) : null,
            'differs' => $differs, 'constraint_ab' => $constraintAb, 'constraint_ba' => $constraintBa,
        ];
    }

    /** Facet value of a member's answer, or null when it is not a usable value. */
    private function value(array $vector, string $key, string $facet): mixed
    {
        if (isset($vector['hidden'][$key])) {
            return null;
        }
        $answer = $vector['answers'][$key] ?? null;
        if ($answer === null || ! empty($answer['u']) || ! empty($answer['d']) || ! empty($answer['r'])) {
            return null;
        }
        $value = $answer[self::FACET[$facet] ?? 's'] ?? null;

        return $value === null || $value === '' || $value === [] ? null : $value;
    }

    /** The expectation holder's flexibility softens a shortfall (not for importance 4). */
    private function lift(float $s, array $holderAnswer): float
    {
        if ($s >= 1.0 || (int) ($holderAnswer['i'] ?? 0) === 4) {
            return $s;
        }
        $f = self::FLEXIBILITY_LIFT[(int) ($holderAnswer['f'] ?? 0)] ?? 0.0;

        return $s + (1 - $s) * $f;
    }

    /** One direction: how well $right (other member) fits $left (this member). 0..1, null if incomparable. */
    public function compare(array $rule, array $leftQ, array $rightQ, mixed $left, mixed $right): ?float
    {
        $params = $rule['params'] ?? [];

        return match ($rule['method']) {
            'matrix' => $this->matrix($params, (string) $this->scalar($left), (string) $this->scalar($right)),
            'ordinal' => $this->ordinal($params, $leftQ, $rightQ, $left, $right),
            'jaccard' => $this->jaccard((array) $left, (array) $right),
            'rank' => $this->rank((array) $left, (array) $right, (int) ($params['top'] ?? 0)),
            'contains' => $this->contains($left, $right),
            'sum_target' => is_numeric($left) && is_numeric($right)
                ? max(0.0, 1 - abs($left + $right - ($t = max(1, (int) ($params['target'] ?? 100)))) / $t) : null,
            default => null,
        };
    }

    private function scalar(mixed $v): mixed
    {
        return is_bool($v) ? (int) $v : (is_array($v) ? implode(',', $v) : $v);
    }

    private function matrix(array $params, string $a, string $b): float
    {
        $cells = $params['cells'] ?? [];
        $symmetric = $params['symmetric'] ?? true;
        foreach ([$a.'|'.$b, $symmetric ? $b.'|'.$a : null, $a.'|*', '*|'.$b, $symmetric ? $b.'|*' : null, $symmetric ? '*|'.$a : null] as $cell) {
            if ($cell !== null && array_key_exists($cell, $cells)) {
                return (float) $cells[$cell];
            }
        }

        return $a === $b ? (float) ($params['diagonal'] ?? 1.0) : (float) ($params['default'] ?? 0.0);
    }

    private function ordinal(array $params, array $leftQ, array $rightQ, mixed $left, mixed $right): ?float
    {
        if (isset($params['cells'])) {
            foreach ([$left.'|'.$right, $right.'|'.$left, $left.'|*', $right.'|*'] as $cell) {
                if (is_scalar($left) && is_scalar($right) && array_key_exists($cell, $params['cells'])) {
                    return (float) $params['cells'][$cell];
                }
            }
        }
        $position = function (array $q, mixed $v): ?float {
            if ($q['ordinals'] !== []) {
                return isset($q['ordinals'][(string) $v]) ? (float) $q['ordinals'][(string) $v] : null;
            }

            return is_numeric($v) ? (float) $v : null;
        };
        $pa = $position($leftQ, $left);
        $pb = $position($rightQ, $right);
        if ($pa === null || $pb === null) {
            return null;
        }
        $range = $leftQ['ordinals'] !== []
            ? max($leftQ['ordinals']) - min($leftQ['ordinals'])
            : (($leftQ['max'] ?? 0) - ($leftQ['min'] ?? 0));
        $tolerance = (float) ($params['tolerance'] ?? 0);
        $distance = abs($pa - $pb);
        if ($distance <= $tolerance) {
            return 1.0;
        }
        $span = max(1.0, $range - $tolerance);

        return max(0.0, 1 - ($distance - $tolerance) / $span);
    }

    private function jaccard(array $a, array $b): ?float
    {
        $a = array_values(array_unique(array_map('strval', $a)));
        $b = array_values(array_unique(array_map('strval', $b)));
        $union = count(array_unique([...$a, ...$b]));

        return $union === 0 ? null : count(array_intersect($a, $b)) / $union;
    }

    /** 1 − normalised Spearman footrule over the union of both orderings (optionally only the top n). */
    private function rank(array $a, array $b, int $top): ?float
    {
        $a = array_values(array_map('strval', $a));
        $b = array_values(array_map('strval', $b));
        if ($a === [] || $b === []) {
            return null;
        }
        if ($top > 0) {
            $a = array_slice($a, 0, $top);
            $b = array_slice($b, 0, $top);
        }
        $items = array_values(array_unique([...$a, ...$b]));
        $n = count($items);
        $pa = array_flip($a);
        $pb = array_flip($b);
        $distance = 0;
        foreach ($items as $item) {
            $distance += abs(($pa[$item] ?? $n) - ($pb[$item] ?? $n));
        }
        $max = intdiv($n * $n, 2) + ($top > 0 ? $n : 0);

        return $max === 0 ? 1.0 : max(0.0, 1 - $distance / $max);
    }

    /** Left is an accepted set (list) or a {min, max} range; right is the other member's value. */
    private function contains(mixed $left, mixed $right): ?float
    {
        if (is_array($left) && array_key_exists('min', $left)) {
            return is_numeric($right) ? (float) ($right >= $left['min'] && $right <= $left['max']) : null;
        }
        $accepted = array_map('strval', array_map(fn ($v) => is_bool($v) ? (int) $v : $v, (array) $left));
        $values = array_map('strval', array_map(fn ($v) => is_bool($v) ? (int) $v : $v, (array) $right));
        if ($values === []) {
            return null;
        }

        return (float) (array_diff($values, $accepted) === []);
    }

    private function summarise(array $domains, array $items, array $dealBreakers, array $confidences, Ruleset $ruleset): array
    {
        $out = [];
        $weighted = 0.0;
        $validWeight = 0.0;
        $valid = 0;
        $comparable = $missing = 0;
        $coveredWeight = $allWeight = 0.0;

        ksort($domains);
        foreach ($domains as $id => $d) {
            $coverage = $d['all'] > 0 ? $d['den'] / $d['all'] : 0.0;
            $meta = $ruleset->domains[$id];
            $isValid = $d['comparable'] >= $meta['min_comparable'] && $coverage * 100 >= $meta['min_coverage'] && $d['den'] > 0;
            $score = $d['den'] > 0 ? (int) round(100 * $d['num'] / $d['den']) : null;
            $out[$id] = [
                'status' => $isValid ? 'valid' : 'insufficient', 'score' => $isValid ? $score : null,
                'band' => $isValid ? self::band($score) : null, 'coverage_pct' => (int) floor($coverage * 100),
                'comparable' => $d['comparable'], 'missing' => $d['missing'],
                'similar' => $d['similar'], 'complementary' => $d['complementary'], 'discuss' => $d['discuss'],
            ];
            if ($isValid) {
                $valid++;
                $weighted += $meta['weight'] * $score;
                $validWeight += $meta['weight'];
            }
            $comparable += $d['comparable'];
            $missing += $d['missing'];
            $coveredWeight += $d['den'];
            $allWeight += $d['all'];
        }

        $totalWeight = $ruleset->scoredDomainWeight();
        $enough = $valid >= $ruleset->minValidDomains && $totalWeight > 0 && $validWeight / $totalWeight >= $ruleset->minWeightShare;
        $hard = collect($dealBreakers)->contains('outcome', 'hard_incompatible');
        $score = ($enough || $hard) && $validWeight > 0 ? (int) round($weighted / $validWeight) : null;

        $coverage = $allWeight > 0 ? $coveredWeight / $allWeight : 0.0;
        $meanConfidence = $confidences === [] ? 0.0 : array_sum($confidences) / count($confidences);
        $confidenceValue = $coverage * $meanConfidence;

        usort($items, fn ($x, $y) => [$y['severity'], $y['weight'], $x['key']] <=> [$x['severity'], $x['weight'], $y['key']]);

        return [
            'status' => $hard ? 'hard_incompatible' : ($enough ? 'complete' : 'insufficient'),
            'score' => $score,
            'band' => $score === null ? null : self::band($score),
            'confidence' => $confidenceValue >= 0.6 ? 'high' : ($confidenceValue >= 0.35 ? 'medium' : 'low'),
            'coverage_pct' => (int) floor($coverage * 100),
            'comparable' => $comparable,
            'missing' => $missing,
            'domains' => $out,
            'items' => $items,
            'deal_breakers' => $dealBreakers,
        ];
    }

    /**
     * One member's own side of the thresholds: whether their answers could support a domain
     * result and an overall result, assuming the other member answered the same questions.
     * This is an upper bound: a pair result also needs the other member's answers.
     *
     * @return array{ready: bool, valid_domains: int, min_valid_domains: int, weight_share_pct: int, min_weight_share_pct: int,
     *               domains: array<int, array{answered: int, applicable: int, coverage_pct: int, min_comparable: int, min_coverage: int, ready: bool}>}
     */
    public function readiness(array $vector, Ruleset $ruleset): array
    {
        $domains = [];
        foreach ($ruleset->questions as $key => $q) {
            if (! $q['scored'] || $q['domain'] === null || isset($vector['hidden'][$key])) {
                continue;
            }
            $d = $q['domain'];
            $domains[$d] ??= ['answered' => 0, 'applicable' => 0, 'den' => 0.0, 'all' => 0.0];
            $answer = $vector['answers'][$key] ?? null;
            $weight = $q['weight'] * (self::IMPORTANCE_FACTOR[(int) ($answer['i'] ?? $q['default_importance'])] ?? 1.0);
            $domains[$d]['applicable']++;
            $domains[$d]['all'] += $weight;
            $usable = $answer !== null && empty($answer['u']) && empty($answer['d']) && empty($answer['r'])
                && collect(['s', 'p', 'e'])->contains(fn ($f) => isset($answer[$f]) && $answer[$f] !== '' && $answer[$f] !== []);
            if ($usable) {
                $domains[$d]['answered']++;
                $domains[$d]['den'] += $weight;
            }
        }

        $out = [];
        $valid = 0;
        $validWeight = 0.0;
        foreach ($domains as $id => $d) {
            $meta = $ruleset->domains[$id];
            $coverage = $d['all'] > 0 ? $d['den'] / $d['all'] : 0.0;
            $ready = $d['answered'] >= $meta['min_comparable'] && $coverage * 100 >= $meta['min_coverage'];
            $out[$id] = [
                'answered' => $d['answered'], 'applicable' => $d['applicable'], 'coverage_pct' => (int) floor($coverage * 100),
                'min_comparable' => (int) $meta['min_comparable'], 'min_coverage' => (int) $meta['min_coverage'], 'ready' => $ready,
            ];
            if ($ready) {
                $valid++;
                $validWeight += $meta['weight'];
            }
        }
        $totalWeight = $ruleset->scoredDomainWeight();
        $share = $totalWeight > 0 ? $validWeight / $totalWeight : 0.0;

        return [
            'ready' => $valid >= $ruleset->minValidDomains && $share >= $ruleset->minWeightShare,
            'valid_domains' => $valid, 'min_valid_domains' => $ruleset->minValidDomains,
            'weight_share_pct' => (int) floor($share * 100), 'min_weight_share_pct' => (int) round($ruleset->minWeightShare * 100),
            'domains' => $out,
        ];
    }

    public static function band(?int $score): ?string
    {
        return match (true) {
            $score === null => null,
            $score >= 75 => 'high',
            $score >= 55 => 'good',
            $score >= 35 => 'medium',
            default => 'low',
        };
    }

    /** @return array{0: string, 1: string} label, tone */
    public static function bandLabel(?string $band): array
    {
        return match ($band) {
            'high' => ['هم‌خوانی زیاد', 'success'],
            'good' => ['هم‌خوانی خوب', 'brand'],
            'medium' => ['هم‌خوانی متوسط', 'warning'],
            'low' => ['هم‌خوانی کم', 'neutral'],
            default => ['اطلاعات کافی نیست', 'neutral'],
        };
    }
}
