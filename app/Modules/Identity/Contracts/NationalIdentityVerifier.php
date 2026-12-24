<?php

namespace App\Modules\Identity\Contracts;

use App\Modules\Identity\Providers\ProviderResult;
use Carbon\CarbonImmutable;

/** Service A: national identity inquiry. */
interface NationalIdentityVerifier
{
    public function name(): string;

    /**
     * Match: the national ID and birth date belong to one person; real adapters
     * also return the registry first and last name for comparison.
     * Implementations must never throw for transport problems: return an Error result.
     */
    public function verify(#[\SensitiveParameter] string $nationalId, CarbonImmutable $birthDate): ProviderResult;
}
