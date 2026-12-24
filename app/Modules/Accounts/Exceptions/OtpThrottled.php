<?php

namespace App\Modules\Accounts\Exceptions;

use RuntimeException;

class OtpThrottled extends RuntimeException
{
    public function __construct(public readonly int $retryAfterSeconds)
    {
        parent::__construct('Too many verification codes requested.');
    }
}
