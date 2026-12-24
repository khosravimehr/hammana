<?php

namespace App\Modules\Questionnaires\Support;

/**
 * Decides whether a conditional question is shown, from the member's own answers.
 * Groups are OR-ed; conditions inside a group are AND-ed. No condition → always shown.
 * Used by the member form and by the scorer (a question counts only if both members saw it).
 */
final class ConditionEvaluator
{
    /**
     * @param  list<list<array{key: string, facet: string, operator: string, value: mixed}>>  $groups
     * @param  array<string, array<string, mixed>>  $answers  question key => facet payload
     */
    public static function visible(array $groups, array $answers): bool
    {
        if ($groups === []) {
            return true;
        }
        foreach ($groups as $group) {
            $ok = true;
            foreach ($group as $condition) {
                if (! self::holds($condition, $answers)) {
                    $ok = false;
                    break;
                }
            }
            if ($ok) {
                return true;
            }
        }

        return false;
    }

    private static function holds(array $c, array $answers): bool
    {
        $payload = $answers[$c['key']] ?? [];
        $actual = ($payload['undecided'] ?? false) || ($payload['declined'] ?? false) ? null : ($payload[$c['facet']] ?? null);
        $answered = filled($actual);
        $expected = $c['value'];
        $values = array_map('strval', (array) $actual);

        return match ($c['operator']) {
            'answered' => $answered,
            'not_answered' => ! $answered,
            'eq' => $answered && in_array((string) (is_bool($expected) ? (int) $expected : $expected), $values, true),
            'in' => $answered && array_intersect($values, array_map('strval', (array) $expected)) !== [],
            'not_in' => $answered && array_intersect($values, array_map('strval', (array) $expected)) === [],
            'gte' => $answered && is_numeric($actual) && $actual >= $expected,
            'lte' => $answered && is_numeric($actual) && $actual <= $expected,
            default => false,
        };
    }
}
