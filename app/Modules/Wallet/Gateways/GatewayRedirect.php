<?php

namespace App\Modules\Wallet\Gateways;

final readonly class GatewayRedirect
{
    public function __construct(public string $url, public string $authority) {}
}
