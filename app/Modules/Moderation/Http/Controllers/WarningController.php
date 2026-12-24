<?php

namespace App\Modules\Moderation\Http\Controllers;

use App\Modules\Moderation\Models\MemberWarning;
use App\Modules\Moderation\Services\ModerationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class WarningController
{
    /** The member confirms they have read a warning (only their own; others get 404). */
    public function acknowledge(Request $request, int $warning, ModerationService $moderation): RedirectResponse
    {
        $model = MemberWarning::where('user_id', $request->user()->id)->find($warning) ?? abort(404);
        $moderation->acknowledge($model, $request->user());

        return redirect()->route('dashboard')->with('status', 'اخطار به‌عنوان خوانده‌شده ثبت شد.');
    }
}
