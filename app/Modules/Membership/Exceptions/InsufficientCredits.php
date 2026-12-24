<?php

namespace App\Modules\Membership\Exceptions;

use RuntimeException;

class InsufficientCredits extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('No spendable introduction credit.');
    }
}
