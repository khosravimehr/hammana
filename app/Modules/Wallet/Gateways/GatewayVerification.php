<?php

namespace App\Modules\Wallet\Gateways;

/** status: paid | failed | cancelled | unknown (temporary error: decide later by reconciliation) */
final readonly class GatewayVerification
{
    public function __construct(
        public string $status,
        public ?string $reference = null,
        public ?string $cardMask = null,
        public ?string $code = null,
    ) {}

    public static function paid(string $reference, ?string $cardMask = null): self
    {
        return new self('paid', $reference, $cardMask);
    }

    public static function failed(string $code): self
    {
        return new self('failed', code: $code);
    }

    public static function cancelled(): self
    {
        return new self('cancelled', code: 'user_cancelled');
    }

    public static function unknown(string $code): self
    {
        return new self('unknown', code: $code);
    }
}
