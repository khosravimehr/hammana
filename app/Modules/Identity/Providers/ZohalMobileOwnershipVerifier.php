<?php

namespace App\Modules\Identity\Providers;

use App\Modules\Identity\Contracts\MobileOwnershipVerifier;

/** Service B via Zohal "Shahkar" (national_code + mobile). */
class ZohalMobileOwnershipVerifier implements MobileOwnershipVerifier
{
    public function __construct(private readonly ZohalClient $client) {}

    public function name(): string
    {
        return 'zohal';
    }

    public function verify(#[\SensitiveParameter] string $nationalId, string $mobile): ProviderResult
    {
        $r = $this->client->post('shahkar', [
            'national_code' => $nationalId,
            'mobile' => $mobile,
        ]);

        if (! $r['ok']) {
            return $r['retryable'] ? ProviderResult::error($r['code'], $r['reference']) : ProviderResult::mismatch($r['reference'], 'mobile_mismatch');
        }

        return match ($r['data']['matched'] ?? null) {
            true => ProviderResult::match($r['reference']),
            false => ProviderResult::mismatch($r['reference'], 'mobile_mismatch'),
            default => ProviderResult::error('zohal_incomplete', $r['reference']),
        };
    }
}
