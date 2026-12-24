<?php

namespace App\Modules\Identity\Enums;

enum ProviderOutcome: string
{
    case Match = 'match';
    case Mismatch = 'mismatch';
    case NotFound = 'not_found';
    case Error = 'error';   // timeout, 5xx, throttling, malformed response: retryable
}
