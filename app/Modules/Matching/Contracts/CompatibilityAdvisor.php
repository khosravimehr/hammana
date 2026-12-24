<?php

namespace App\Modules\Matching\Contracts;

/**
 * Turns compatibility factors into member-facing sentences. The input is anonymised:
 * rule names, explanation templates and factor strengths only, never names, contact
 * details, national IDs or raw answers. The deterministic advisor is the default and
 * the fallback; an AI-backed advisor can implement this port later.
 */
interface CompatibilityAdvisor
{
    /**
     * @param  list<array{name: string, explanation: string, strength: float, weight: int, symmetric: bool}>  $factors
     * @return array{strengths: list<string>, differences: list<string>}
     */
    public function explain(array $factors): array;
}
