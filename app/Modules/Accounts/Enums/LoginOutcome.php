<?php

namespace App\Modules\Accounts\Enums;

enum LoginOutcome
{
    case Success;
    case InvalidCredentials;
    case Throttled;
    case Suspended;
    case Deactivated;
}
