<?php

namespace App\Modules\Members\Jobs;

use App\Modules\Members\Models\MemberProfile;
use App\Modules\Members\Services\ProfileService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Re-evaluates every profile after an admin changes which attributes are required. */
class RecomputeProfileCompletion implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $timeout = 600;

    public function handle(ProfileService $profiles): void
    {
        MemberProfile::query()->with('user')->chunkById(200, function ($chunk) use ($profiles) {
            foreach ($chunk as $profile) {
                $profiles->refreshCompletion($profile);
            }
        });
    }
}
