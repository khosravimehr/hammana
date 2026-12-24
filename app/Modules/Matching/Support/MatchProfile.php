<?php

namespace App\Modules\Matching\Support;

/**
 * The matching view of one member: only the values rules need, keyed by source
 * ("profile:age", "attribute:smoking", "question:life_priority"). Contains no
 * names, contact details or identity data.
 */
final class MatchProfile
{
    /** @param array<string, mixed> $values */
    public function __construct(
        public readonly int $userId,
        public readonly array $values,
    ) {}

    public function get(string $source): mixed
    {
        return $this->values[$source] ?? null;
    }
}
