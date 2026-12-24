<?php

namespace App\Modules\Wallet\Exceptions;

use RuntimeException;

class InsufficientFunds extends RuntimeException
{
    public function __construct(public readonly int $shortRial = 0)
    {
        parent::__construct('Wallet balance is insufficient.');
    }
}
