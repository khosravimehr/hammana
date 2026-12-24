<?php

namespace App\Modules\Matching\Assessment;

/**
 * The published questionnaires compiled into plain arrays: everything the scorer needs and
 * nothing else. Identified by a hash of the published versions, domain settings, thresholds
 * and scoring version, so every stored result names the exact rules it was computed under.
 *
 * questions[key] = [
 *   id, version_id, schema_hash, domain (id|null), weight, default_importance, dealbreaker (bool),
 *   strategy, scored (bool), type, primary, facets, topic, min, max, ordinals (value => position),
 *   rules: list<[strategy, method, left, right, right_key, params, combine, share]>,
 *   conditions: list<list<[key, facet, operator, value]>>   // groups OR-ed, rows AND-ed
 * ]
 * domains[id] = [id, key, title, weight, min_coverage, min_comparable]
 */
final class Ruleset
{
    public function __construct(
        public readonly string $hash,
        public readonly string $scoringVersion,
        public readonly array $domains,
        public readonly array $questions,
        public readonly int $minValidDomains,
        public readonly float $minWeightShare,
    ) {}

    public function question(string $key): ?array
    {
        return $this->questions[$key] ?? null;
    }

    /** Total weight of the domains that have at least one scored question. */
    public function scoredDomainWeight(): float
    {
        $ids = [];
        foreach ($this->questions as $q) {
            if ($q['scored'] && $q['domain'] !== null) {
                $ids[$q['domain']] = true;
            }
        }

        return array_sum(array_map(fn ($id) => $this->domains[$id]['weight'] ?? 0, array_keys($ids)));
    }

    public function toArray(): array
    {
        return get_object_vars($this);
    }

    public static function fromArray(array $data): self
    {
        return new self($data['hash'], $data['scoringVersion'], $data['domains'], $data['questions'], $data['minValidDomains'], $data['minWeightShare']);
    }
}
