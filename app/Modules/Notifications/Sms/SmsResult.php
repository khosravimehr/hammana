<?php

namespace App\Modules\Notifications\Sms;

final readonly class SmsResult
{
    private function __construct(
        public bool $successful,
        public ?string $providerMessageId,
        public bool $retryable,
        public ?string $errorCode,
    ) {}

    public static function sent(?string $providerMessageId): self
    {
        return new self(true, $providerMessageId, false, null);
    }

    /** Temporary failure (timeout, 5xx, provider throttling): the job retries. */
    public static function retryable(string $errorCode): self
    {
        return new self(false, null, true, $errorCode);
    }

    /** Permanent failure (invalid number, bad credentials, rejected template). */
    public static function failed(string $errorCode): self
    {
        return new self(false, null, false, $errorCode);
    }
}
