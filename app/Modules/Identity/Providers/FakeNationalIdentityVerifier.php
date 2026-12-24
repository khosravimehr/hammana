<?php

namespace App\Modules\Identity\Providers;

use App\Modules\Identity\Contracts\NationalIdentityVerifier;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * LOCAL/TEST ONLY (refused in production). Deterministic by national ID, see
 * config zaryab.identity.fake.scenarios; other IDs match without returning names.
 */
class FakeNationalIdentityVerifier implements NationalIdentityVerifier
{
    /** @param array<string, string> $scenarios */
    public function __construct(private readonly array $scenarios = []) {}

    public function name(): string
    {
        return 'fake';
    }

    public function verify(#[\SensitiveParameter] string $nationalId, CarbonImmutable $birthDate): ProviderResult
    {
        $reference = 'FAKE-A-'.Str::upper(Str::random(8));

        return match ($this->scenarios[$nationalId] ?? null) {
            'a_not_found' => ProviderResult::notFound($reference),
            // Registry names that never match a real member's name.
            'a_name_mismatch' => ProviderResult::match($reference, 'نام‌ثبتی', 'نام‌خانوادگی‌ثبتی'),
            'a_error' => ProviderResult::error('fake_timeout'),
            default => ProviderResult::match($reference),
        };
    }
}
