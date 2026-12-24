<?php

namespace App\Modules\Members\Http\Controllers;

use App\Modules\Identity\Enums\VerificationStatus;
use App\Modules\Identity\Services\IdentityVerificationService;
use App\Modules\Matching\Assessment\AssessmentService;
use App\Modules\Members\Services\PhotoService;
use App\Modules\Members\Services\ProfileService;
use App\Modules\Membership\Services\CreditLedger;
use App\Modules\Messaging\Services\MessagingService;
use App\Modules\Moderation\Services\ModerationService;
use App\Modules\Questionnaires\Services\MemberQuestionnaires;
use App\Modules\Questionnaires\Services\ProgressService;
use App\Modules\Referrals\Services\ReferralService;
use App\Modules\Wallet\Services\WalletLedger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class DashboardController
{
    public function __invoke(Request $request, ProfileService $profiles, PhotoService $photos, IdentityVerificationService $identity, ProgressService $progressService): View|RedirectResponse
    {
        $user = $request->user();

        // Staff without a member account work in the admin panel.
        if (! $user->isMember()) {
            return redirect($user->homeRoute());
        }

        $profile = $profiles->profile($user);
        $states = $identity->states($user);
        $photo = $photos->current($user);
        $pendingPhoto = $photos->pending($user);
        $questionnaires = app(MemberQuestionnaires::class)->overview($user);

        $checklist = [
            [
                'done' => $profile->isComplete(),
                'title' => 'تکمیل پروفایل',
                'text' => $profile->isComplete() ? 'پروفایل شما کامل است.' : 'مانده: '.implode('، ', $profiles->missing($profile)),
                'url' => route('profile.edit'),
                'action' => $profile->isComplete() ? 'ویرایش' : 'تکمیل پروفایل',
            ],
            [
                'done' => $photo !== null,
                'title' => 'عکس پروفایل',
                'text' => match (true) {
                    $photo !== null => 'عکس شما تأیید شده است.',
                    $pendingPhoto !== null => 'عکس شما در انتظار بررسی است.',
                    default => 'اختیاری، اما معرفی‌های بهتری به همراه دارد.',
                },
                'url' => route('profile.edit', ['step' => 4]),
                'action' => $photo || $pendingPhoto ? 'مدیریت عکس' : 'افزودن عکس',
            ],
            (function () use ($user, $progressService, $questionnaires) {
                $basicDone = $progressService->basicComplete($user);
                $totals = $questionnaires['totals'];

                return [
                    'done' => $basicDone && $totals['answered'] > 0,
                    'title' => 'پرسشنامه‌های من',
                    'text' => $basicDone
                        ? fa_num($totals['answered']).' از '.fa_num($totals['visible']).' پرسش پاسخ داده شده؛ تکمیل بخش‌های تفصیلی، پیشنهادها را دقیق‌تر می‌کند.'
                        : 'پرسش‌های الزامی پرسشنامهٔ پایه را کامل کنید؛ برای ارسال درخواست آشنایی لازم است.',
                    'url' => route('questionnaires.index'),
                    'action' => $totals['answered'] > 0 ? 'ادامه پرسشنامه‌ها' : 'شروع پرسشنامه‌ها',
                ];
            })(),
            [
                'done' => $states['A']->isVerified() && $states['B']->isVerified(),
                'title' => 'احراز هویت',
                'text' => 'استعلام هویت: '.$states['A']->status->label().' · تطبیق موبایل: '.$states['B']->status->label(),
                'url' => route('identity'),
                'action' => 'احراز هویت',
                'pending' => $states['A']->status === VerificationStatus::Pending || $states['B']->status === VerificationStatus::Pending,
            ],
        ];

        return view('members.dashboard', [
            'invited' => app(ReferralService::class)->awaitingQualification($user),
            'user' => $user,
            'checklist' => $checklist,
            'questionnaires' => $questionnaires,
            'readiness' => app(AssessmentService::class)->readiness($user),
            'readyCount' => collect($checklist)->where('done', true)->count(),
            'notifications' => $user->notifications()->latest()->limit(5)->get(),
            'unreadCount' => $user->unreadNotifications()->count(),
            'summary' => [
                'credits' => app(CreditLedger::class)->available($user->id),
                'balance' => app(WalletLedger::class)->balance($user->id),
                'incoming' => DB::table('introduction_requests')->where(['recipient_id' => $user->id, 'status' => 'pending'])->count(),
                'outgoing' => DB::table('introduction_requests')->where(['sender_id' => $user->id, 'status' => 'pending'])->count(),
                'accepted' => DB::table('introduction_requests')->where('status', 'accepted')->where(fn ($q) => $q->where('sender_id', $user->id)->orWhere('recipient_id', $user->id))->count(),
                'unreadMessages' => app(MessagingService::class)->unreadCount($user),
                'referrals' => app(ReferralService::class)->progress($user),
            ],
            'warnings' => app(ModerationService::class)->unacknowledged($user->id),
            'restrictions' => app(ModerationService::class)->activeFor($user->id),
        ]);
    }
}
