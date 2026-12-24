<?php

namespace App\Modules\Matching\Advisors;

use App\Modules\Matching\Contracts\CompatibilityAdvisor;

class DeterministicAdvisor implements CompatibilityAdvisor
{
    public function explain(array $factors): array
    {
        $byWeight = collect($factors)->sortByDesc(fn ($f) => [$f['weight'], $f['strength']]);

        return [
            'strengths' => $byWeight->filter(fn ($f) => $f['strength'] >= 0.75)->take(4)->pluck('explanation')->values()->all(),
            'differences' => $byWeight->filter(fn ($f) => $f['strength'] <= 0.25 && ($f['symmetric'] ?? false))->take(3)
                ->map(fn ($f) => "در «{$f['name']}» دیدگاه یا شرایط شما متفاوت است.")->values()->all(),
        ];
    }
}
