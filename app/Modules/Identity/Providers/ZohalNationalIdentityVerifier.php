<?php

namespace App\Modules\Identity\Providers;

use App\Modules\Identity\Contracts\NationalIdentityVerifier;
use Carbon\CarbonImmutable;

/** Service A via Zohal "national identity inquiry" (national_code + birth_date). */
class ZohalNationalIdentityVerifier implements NationalIdentityVerifier
{
    public function __construct(private readonly ZohalClient $client) {}

    public function name(): string
    {
        return 'zohal';
    }

    public function verify(#[\SensitiveParameter] string $nationalId, CarbonImmutable $birthDate): ProviderResult
    {
        $r = $this->client->post('national_identity', [
            'national_code' => $nationalId,
            'birth_date' => ZohalClient::jalaliDate($birthDate),
        ]);

        if (! $r['ok']) {
            return $r['retryable'] ? ProviderResult::error($r['code'], $r['reference']) : ProviderResult::notFound($r['reference']);
        }

        if (($r['data']['matched'] ?? null) === false) {
            return ProviderResult::notFound($r['reference']);
        }

        if (array_key_exists('matched', $r['data']) && $r['data']['matched'] !== true) {
            return ProviderResult::error('zohal_incomplete', $r['reference']);
        }

        $first = $r['data']['first_name'] ?? null;
        $last = $r['data']['last_name'] ?? null;

        // A positive answer without names cannot be compared: treat as a provider error.
        if (! is_string($first) || ! is_string($last) || trim($first) === '' || trim($last) === '') {
            return ProviderResult::error('zohal_incomplete', $r['reference']);
        }

        return ProviderResult::match($r['reference'], $first, $last);
    }
}
