<?php

namespace App\Modules\Introductions\Events;

use App\Modules\Introductions\Models\IntroductionRequest;
use Illuminate\Foundation\Events\Dispatchable;

class IntroductionAccepted
{
    use Dispatchable;

    public function __construct(public readonly IntroductionRequest $request) {}
}
