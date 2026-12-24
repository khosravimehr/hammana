<?php

namespace App\Modules\Identity\Contracts;

use App\Modules\Identity\Providers\ProviderResult;

/** Service B: mobile number ownership (Shahkar). */
interface MobileOwnershipVerifier
{
    public function name(): string;

    /** Match when $mobile (09xxxxxxxxx) is registered to the owner of $nationalId. */
    public function verify(#[\SensitiveParameter] string $nationalId, string $mobile): ProviderResult;
}
