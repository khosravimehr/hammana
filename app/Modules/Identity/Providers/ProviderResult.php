<?php

namespace App\Modules\Identity\Providers;

use App\Modules\Identity\Enums\ProviderOutcome;

/**
 * Result of one provider call. Returned names live only in memory for the
 * comparison and are never persisted or logged.
 */
final readonly class ProviderResult
{
    public function __construct(
        public ProviderOutcome $outcome,
        public ?string $reference = null,
        public ?string $code = null,
        public ?string $firstName = null,
        public ?string $lastName = null,
    ) {}

    public static function match(?string $reference = null, ?string $firstName = null, ?string $lastName = null): self
    {
        return new self(ProviderOutcome::Match, $reference, null, $firstName, $lastName);
    }

    public static function mismatch(?string $reference = null, string $code = 'mismatch'): self
    {
        return new self(ProviderOutcome::Mismatch, $reference, $code);
    }

    public static function notFound(?string $reference = null): self
    {
        return new self(ProviderOutcome::NotFound, $reference, 'not_found');
    }

    public static function error(string $code, ?string $reference = null): self
    {
        return new self(ProviderOutcome::Error, $reference, $code);
    }

    public function returnedNames(): bool
    {
        return $this->firstName !== null && $this->lastName !== null;
    }
}
