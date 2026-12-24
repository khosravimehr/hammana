<?php

namespace App\Modules\Accounts\Livewire;

use App\Modules\Accounts\Services\AccountLifecycleService;
use App\Modules\Accounts\Services\PasswordService;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Account security for every signed-in user: password change and active sessions. */
#[Layout('components.layouts.app')]
#[Title('امنیت حساب')]
class AccountSecurity extends Component
{
    public string $current_password = '';

    public string $password = '';

    public string $password_confirmation = '';

    public string $logout_password = '';

    #[Locked]
    public ?string $notice = null;

    public function changePassword(PasswordService $passwords): void
    {
        $this->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'confirmed', 'different:current_password', Password::defaults()],
        ], [
            'current_password.required' => 'رمز عبور فعلی را وارد کنید.',
            'password.different' => 'رمز تازه باید با رمز فعلی متفاوت باشد.',
        ], ['password' => 'رمز عبور تازه']);

        $ok = $passwords->change(Auth::user(), $this->current_password, $this->password, session()->getId());
        $this->reset('current_password', 'password', 'password_confirmation');

        if (! $ok) {
            $this->addError('current_password', 'رمز عبور فعلی نادرست است.');

            return;
        }

        $this->notice = 'رمز عبور تغییر کرد و نشست‌های دیگر شما بسته شد.';
    }

    public function logoutOtherSessions(PasswordService $passwords, AuditLogger $audit): void
    {
        $this->validate(['logout_password' => ['required', 'string']], ['logout_password.required' => 'برای تأیید، رمز عبور را وارد کنید.']);

        $user = Auth::user();

        if (! Hash::check($this->logout_password, $user->password)) {
            $this->reset('logout_password');
            $this->addError('logout_password', 'رمز عبور نادرست است.');

            return;
        }

        $this->reset('logout_password');
        $count = $passwords->terminateSessions($user, session()->getId());
        $audit->log('auth.sessions_terminated', $user, ['count' => $count], $user);
        $this->notice = 'از همه دستگاه‌های دیگر خارج شدید.';
    }

    // ── Deactivation / deletion (members and family accounts) ─────────────

    public string $closeMode = 'deactivate';

    public string $close_password = '';

    public string $close_reason = '';

    public bool $close_confirm = false;

    public function closeAccount(AccountLifecycleService $lifecycle)
    {
        $this->validate([
            'closeMode' => ['required', 'in:deactivate,delete'],
            'close_password' => ['required', 'string'],
            'close_reason' => ['nullable', 'string', 'max:300'],
            'close_confirm' => [$this->closeMode === 'delete' ? 'accepted' : 'nullable'],
        ], [
            'close_password.required' => 'برای تأیید، رمز عبور را وارد کنید.',
            'close_confirm.accepted' => 'برای حذف حساب، این گزینه را تأیید کنید.',
        ]);

        $user = Auth::user();
        try {
            $this->closeMode === 'delete'
                ? $lifecycle->requestDeletion($user, $this->close_password, $this->close_reason ?: null)
                : $lifecycle->deactivate($user, $this->close_password, $this->close_reason ?: null);
        } catch (\InvalidArgumentException $e) {
            $this->reset('close_password');
            $this->addError('close_password', $e->getMessage() === 'password' ? 'رمز عبور نادرست است.' : 'این کار برای حساب شما ممکن نیست؛ با پشتیبانی تماس بگیرید.');

            return null;
        }

        Auth::guard('web')->logout();
        session()->invalidate();
        session()->regenerateToken();
        session()->flash('status', $this->closeMode === 'delete'
            ? 'درخواست حذف حساب ثبت شد. اگر پشیمان شدید، کافی است پیش از پایان مهلت وارد شوید.'
            : 'حساب شما غیرفعال شد. هر زمان بخواهید با ورود دوباره فعال می‌شود.');

        return $this->redirectRoute('login');
    }

    public function render()
    {
        $sessions = DB::table('sessions')
            ->where('user_id', Auth::id())
            ->orderByDesc('last_activity')
            ->get(['id', 'ip_address', 'user_agent', 'last_activity'])
            ->map(fn ($s) => (object) [
                'current' => $s->id === session()->getId(),
                'ip' => $s->ip_address,
                'agent' => $this->describeAgent((string) $s->user_agent),
                'last_activity' => Carbon::createFromTimestamp($s->last_activity),
            ]);

        return view('accounts.security', [
            'sessions' => $sessions,
            'googleEnabled' => (bool) config('zaryab.google.enabled'),
            'google' => Auth::user()->socialAccounts()->where('provider', 'google')->first(),
            'canClose' => ! Auth::user()->isStaff() && ! Auth::user()->hasAnyRole(['counselor', 'center_manager']),
            'graceDays' => (int) setting('account.deletion_grace_days'),
        ]);
    }

    private function describeAgent(string $agent): string
    {
        $browser = match (true) {
            str_contains($agent, 'Edg/') => 'Edge',
            str_contains($agent, 'Chrome/') => 'Chrome',
            str_contains($agent, 'Firefox/') => 'Firefox',
            str_contains($agent, 'Safari/') => 'Safari',
            default => 'مرورگر ناشناخته',
        };
        $os = match (true) {
            str_contains($agent, 'Android') => 'Android',
            str_contains($agent, 'iPhone') || str_contains($agent, 'iPad') => 'iOS',
            str_contains($agent, 'Windows') => 'Windows',
            str_contains($agent, 'Mac OS') => 'macOS',
            str_contains($agent, 'Linux') => 'Linux',
            default => '',
        };

        return trim($browser.' '.($os ? '· '.$os : ''));
    }
}
