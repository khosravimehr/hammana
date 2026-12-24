<?php

namespace App\Modules\Referrals\Livewire;

use App\Modules\Referrals\Models\Referral;
use App\Modules\Referrals\Models\ReferralReward;
use App\Modules\Referrals\Services\ReferralService;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('دعوت از دوستان')]
class ReferralsPage extends Component
{
    public string $mobile = '';

    /** Show the member's first name in the invitation SMS (off by default: the SMS reveals they use hammana). */
    public bool $includeName = false;

    #[Locked]
    public ?string $notice = null;

    public function invite(ReferralService $referrals): void
    {
        $this->notice = null;
        $this->validate(['mobile' => ['required', 'string', 'max:20']], ['mobile.required' => 'شماره موبایل را وارد کنید.']);

        try {
            $referrals->invite(Auth::user(), $this->mobile, $this->includeName);
        } catch (InvalidArgumentException $e) {
            $this->addError('mobile', match ($e->getMessage()) {
                'identity_required' => 'برای دعوت از دوستان، ابتدا احراز هویت خود را تکمیل کنید.',
                'invalid' => 'شماره موبایل معتبر نیست.',
                'self' => 'نمی‌توانید خودتان را دعوت کنید.',
                'daily_limit' => 'سقف دعوت‌های امروز پر شده است. فردا دوباره تلاش کنید.',
                default => 'این شماره قابل دعوت نیست (ممکن است قبلاً عضو یا دعوت شده باشد).',
            });

            return;
        }

        $this->mobile = '';
        $this->notice = 'پیامک دعوت ارسال شد. وقتی دوستتان ثبت‌نام، تکمیل پروفایل و احراز هویت را انجام دهد، معرفی او موفق شمرده می‌شود.';
    }

    public function render(ReferralService $referrals)
    {
        return view('referrals.page', [
            'canInvite' => $referrals->canInvite(Auth::user()),
            'progress' => $referrals->progress(Auth::user()),
            'referrals' => Referral::where('referrer_id', Auth::id())->latest('id')->limit(50)->get(),
            'rewards' => ReferralReward::where('user_id', Auth::id())->latest('id')->get(),
            'preview' => $referrals->inviteMessage(Auth::user(), $this->includeName),
        ]);
    }
}
