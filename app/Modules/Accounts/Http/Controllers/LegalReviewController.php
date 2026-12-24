<?php

namespace App\Modules\Accounts\Http\Controllers;

use App\Modules\Accounts\Services\LegalService;
use App\Support\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Asks a signed-in member to accept materially changed terms / privacy policy. */
class LegalReviewController
{
    public function show(Request $request, LegalService $legal): View|RedirectResponse
    {
        $pending = $legal->pendingFor($request->user());
        if ($pending->isEmpty()) {
            return redirect($request->user()->homeRoute());
        }

        return view('legal.review', ['documents' => $pending]);
    }

    public function accept(Request $request, LegalService $legal, AuditLogger $audit): RedirectResponse
    {
        $request->validate(['accept' => ['accepted']], ['accept.accepted' => 'برای ادامه، پذیرش متن‌های تازه را تأیید کنید.']);

        $user = $request->user();
        $pending = $legal->pendingFor($user);
        $legal->recordAcceptance($user, $request->ip(), $request->userAgent());
        $audit->log('legal.reaccepted', $user, ['documents' => $pending->pluck('id')->all()], $user);

        return redirect($user->homeRoute())->with('status', 'سپاس؛ پذیرش متن‌های تازه ثبت شد.');
    }
}
