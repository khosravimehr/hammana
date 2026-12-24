<?php

namespace App\Modules\Identity\Providers;

use App\Modules\Identity\Contracts\MobileOwnershipVerifier;
use Illuminate\Support\Str;

/** LOCAL/TEST ONLY (refused in production). Deterministic by national ID. */
class FakeMobileOwnershipVerifier implements MobileOwnershipVerifier
{
    /** @param array<string, string> $scenarios */
    public function __construct(private readonly array $scenarios = []) {}

    public function name(): string
    {
        return 'fake';
    }

    public function verify(#[\SensitiveParameter] string $nationalId, string $mobile): ProviderResult
    {
        $reference = 'FAKE-B-'.Str::upper(Str::random(8));

        return match ($this->scenarios[$nationalId] ?? null) {
            'b_mismatch' => ProviderResult::mismatch($reference, 'mobile_mismatch'),
            'b_error' => ProviderResult::error('fake_unavailable'),
            default => ProviderResult::match($reference),
        };
    }
}
