<?php

namespace App\Modules\Admin\Livewire;

use App\Models\User;
use App\Modules\Accounts\Http\Middleware\RequireRecentPassword;
use App\Modules\Accounts\Services\AccountStatusService;
use App\Modules\Accounts\Services\StaffRoleService;
use App\Modules\Identity\Enums\VerificationService;
use App\Modules\Identity\Exceptions\IdentityActionRefused;
use App\Modules\Identity\Models\IdentityVerificationAttempt;
use App\Modules\Identity\Services\IdentityVerificationService;
use App\Modules\Members\Models\MemberProfile;
use App\Modules\Members\Services\PhotoService;
use App\Modules\Members\Services\ProfileService;
use App\Modules\Membership\Exceptions\InsufficientCredits;
use App\Modules\Membership\Models\CreditTransaction;
use App\Modules\Membership\Services\CreditLedger;
use App\Modules\Membership\Services\MembershipService;
use App\Modules\Moderation\Enums\RestrictionType;
use App\Modules\Moderation\Models\MemberRestriction;
use App\Modules\Moderation\Models\MemberWarning;
use App\Modules\Moderation\Models\Report;
use App\Modules\Moderation\Services\ModerationService;
use App\Modules\Wallet\Exceptions\InsufficientFunds;
use App\Modules\Wallet\Services\WalletAdminService;
use App\Modules\Wallet\Services\WalletLedger;
use App\Support\Audit\AuditLog;
use App\Support\Iran\Digits;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Layout('components.layouts.admin')]
class UserShow extends Component
{
    #[Locked]
    public int $userId;

    public bool $showSuspend = false;

    public bool $showReactivate = false;

    public string $reason = '';

    public string $note = '';

    /** @var list<string> */
    public array $staffRoles = [];

    #[Locked]
    public ?string $notice = null;

    #[Locked]
    public string $noticeTone = 'success';

    public function mount(User $user): void
    {
        $this->userId = $user->id;
        $this->staffRoles = $user->getRoleNames()->intersect(config('zaryab-permissions.staff_roles'))->values()->all();
    }

    public function suspend(AccountStatusService $service): void
    {
        $this->validate(['reason' => ['required', 'string', 'min:5', 'max:500']], [
            'reason.required' => 'دلیل تعلیق را بنویسید.',
            'reason.min' => 'دلیل تعلیق را کامل‌تر بنویسید.',
        ]);

        $this->guarded(fn () => $service->suspend($this->user(), $this->reason, Auth::user()));
        $this->reset('reason', 'showSuspend');
        $this->notice ??= 'حساب تعلیق شد و نشست‌های فعال آن بسته شد.';
    }

    public function reactivate(AccountStatusService $service): void
    {
        $this->validate(['note' => ['nullable', 'string', 'max:500']]);

        $this->guarded(fn () => $service->reactivate($this->user(), Auth::user(), $this->note ?: null));
        $this->reset('note', 'showReactivate');
        $this->notice ??= 'حساب دوباره فعال شد.';
    }

    public function saveRoles(StaffRoleService $service)
    {
        // Role changes need a recently re-entered password.
        if (! RequireRecentPassword::isRecent()) {
            session()->put('url.intended', route('admin.users.show', $this->userId));

            return $this->redirectRoute('password.confirm');
        }

        $this->validate(['staffRoles' => ['array'], 'staffRoles.*' => ['string']]);

        $this->guarded(fn () => $service->syncStaffRoles($this->user(), $this->staffRoles, Auth::user()));
        $this->notice ??= 'نقش‌های کاربر ذخیره شد.';

        return null;
    }

    // ── Identity (identity.retry / identity.override) ─────────────────────

    public bool $showOverride = false;

    public bool $showIdentityReset = false;

    #[Locked]
    public string $overrideService = 'A';

    #[Locked]
    public ?int $reviewSubmission = null;

    public string $reviewResult = 'approve';

    public string $identityReason = '';

    public function lookupIdentity(string $service, IdentityVerificationService $identity): void
    {
        abort_unless(Auth::user()->can('identity.retry') && Auth::user()->can('identity.view'), 403);
        $step = VerificationService::tryFrom($service) ?? abort(404);
        $this->guarded(function () use ($identity, $step) {
            $result = $identity->request($this->user(), $step, 'admin_direct', Auth::user());
            $this->notice = $result->status->value === 'pending'
                ? 'درخواست استعلام ثبت شد. وضعیت این مرحله در بخش احراز هویت به‌روز می‌شود.'
                : $step->label().' — '.$result->status->label();
            if (in_array($result->status->value, ['failed', 'error'], true)) {
                $this->noticeTone = 'danger';
            }
        });
    }

    public function retryIdentity(string $service, IdentityVerificationService $identity): void
    {
        $service = VerificationService::tryFrom($service) ?? abort(404);
        $this->guarded(function () use ($identity, $service) {
            $identity->retry($identity->state($this->user(), $service), Auth::user());
            $this->notice = 'استعلام دوباره انجام شد؛ نتیجه در همین صفحه نمایش داده می‌شود.';
        });
    }

    public function openOverride(string $service, IdentityVerificationService $identity): void
    {
        abort_unless(Auth::user()->can('identity.override'), 403);
        $step = VerificationService::tryFrom($service) ?? abort(404);
        $state = $identity->state($this->user(), $step);
        $this->overrideService = $step->value;
        $this->reviewSubmission = $state->awaitingReview() ? $state->attemptLog()->value('id') : null;
        $this->reviewResult = $this->reviewSubmission ? '' : 'approve';
        $this->identityReason = '';
        $this->resetValidation();
        $this->showOverride = true;
    }

    public function overrideIdentity(IdentityVerificationService $identity): void
    {
        abort_unless(Auth::user()->can('identity.override'), 403);
        $this->validate(['reviewResult' => 'required|in:approve,reject'], [
            'reviewResult.required' => 'نتیجه بررسی را انتخاب کنید.',
        ]);
        $this->validateReason();
        $this->guarded(function () use ($identity) {
            $identity->override($this->user(), VerificationService::from($this->overrideService), Auth::user(), $this->identityReason, $this->reviewSubmission, $this->reviewResult === 'approve');
            $this->notice = 'نتیجه بررسی دستی ثبت شد و به عضو اطلاع داده شد.';
        });
        $this->reset('showOverride', 'identityReason', 'reviewSubmission', 'reviewResult');
    }

    public function resetIdentity(IdentityVerificationService $identity): void
    {
        $this->validateReason();
        $this->guarded(function () use ($identity) {
            $identity->reset($this->user(), Auth::user(), $this->identityReason);
            $this->notice = 'احراز هویت بازنشانی شد؛ عضو اکنون می‌تواند اطلاعات هویتی را اصلاح کند.';
        });
        $this->reset('showIdentityReset', 'identityReason');
    }

    // ── Credits (credits.view / credits.adjust) ──────────────────────────

    public bool $showCredits = false;

    public string $creditMode = 'grant';

    public string $creditAmount = '1';

    public string $creditDays = '30';

    public string $creditNote = '';

    public function adjustCredits(CreditLedger $ledger): void
    {
        $this->validate([
            'creditMode' => ['required', 'in:grant,deduct'],
            'creditAmount' => ['required', 'integer', 'between:1,100'],
            'creditDays' => ['nullable', 'integer', 'between:1,3650'],
            'creditNote' => ['required', 'string', 'min:5', 'max:300'],
        ], ['creditNote.required' => 'دلیل را بنویسید.'], ['creditAmount' => 'تعداد', 'creditDays' => 'مدت اعتبار', 'creditNote' => 'دلیل']);

        $this->guarded(function () use ($ledger) {
            try {
                $this->creditMode === 'grant'
                    ? $ledger->adminGrant($this->user(), (int) $this->creditAmount, $this->creditDays !== '' ? now()->addDays((int) $this->creditDays) : null, $this->creditNote, Auth::user())
                    : $ledger->adminDeduct($this->user(), (int) $this->creditAmount, $this->creditNote, Auth::user());
                $this->notice = $this->creditMode === 'grant' ? 'اعتبار به حساب عضو اضافه شد.' : 'اعتبار از حساب عضو کسر شد.';
            } catch (InsufficientCredits) {
                $this->noticeTone = 'danger';
                $this->notice = 'اعتبار قابل استفاده عضو کمتر از مقدار کسر است.';
            }
        });
        $this->reset('showCredits', 'creditNote');
    }

    // ── Membership and wallet (membership.manage / payments.refund) ──────

    public bool $showDays = false;

    public string $grantDays = '30';

    public bool $showWithdrawal = false;

    public string $withdrawToman = '';

    public string $moneyNote = '';

    public function grantMembershipDays(MembershipService $memberships): void
    {
        $this->validate(['grantDays' => ['required', 'integer', 'between:1,365'], 'moneyNote' => ['required', 'string', 'min:5', 'max:300']],
            ['moneyNote.required' => 'دلیل را بنویسید.'], ['grantDays' => 'روز']);
        $this->guarded(function () use ($memberships) {
            $memberships->grantDays($this->user(), (int) $this->grantDays, $this->moneyNote, Auth::user());
            $this->notice = fa_num((int) $this->grantDays).' روز عضویت به این عضو داده شد.';
        });
        $this->reset('showDays', 'moneyNote');
    }

    public function recordWithdrawal(WalletAdminService $wallets): void
    {
        $this->withdrawToman = str_replace([',', '٬'], '', Digits::toLatin($this->withdrawToman));
        $this->validate(['withdrawToman' => ['required', 'integer', 'min:1000'], 'moneyNote' => ['required', 'string', 'min:5', 'max:500']],
            ['moneyNote.required' => 'شرح پرداخت (شماره پیگیری بانکی) را بنویسید.'], ['withdrawToman' => 'مبلغ']);
        $this->guarded(function () use ($wallets) {
            try {
                $wallets->recordWithdrawal($this->user(), (int) $this->withdrawToman * 10, $this->moneyNote, Auth::user());
                $this->notice = 'برداشت ثبت شد.';
            } catch (InsufficientFunds) {
                $this->noticeTone = 'danger';
                $this->notice = 'موجودی کیف پول کمتر از مبلغ برداشت است.';
            }
        });
        $this->reset('showWithdrawal', 'moneyNote', 'withdrawToman');
    }

    // ── Moderation (members.restrict) ─────────────────────────────────────

    /** Report the moderator came from (links the warning/restriction to it). */
    #[Url(as: 'report')]
    public ?int $reportId = null;

    public bool $showWarn = false;

    public bool $showRestrict = false;

    public string $warnMessage = '';

    public string $restrictType = 'introductions';

    public string $restrictDays = '7';

    public string $restrictReason = '';

    public function warn(ModerationService $moderation): void
    {
        $this->validate(['warnMessage' => ['required', 'string', 'min:10', 'max:1000']],
            ['warnMessage.required' => 'متن اخطار را بنویسید.', 'warnMessage.min' => 'متن اخطار را کامل‌تر بنویسید.']);

        $this->guarded(function () use ($moderation) {
            $moderation->warn($this->user(), $this->warnMessage, Auth::user(), $this->linkedReport());
            $this->notice = 'اخطار ثبت شد و به عضو اطلاع داده شد.';
        });
        $this->reset('showWarn', 'warnMessage');
    }

    public function restrict(ModerationService $moderation): void
    {
        $this->validate([
            'restrictType' => ['required', 'in:'.implode(',', array_column(RestrictionType::cases(), 'value'))],
            'restrictDays' => ['nullable', 'integer', 'between:1,365'],
            'restrictReason' => ['required', 'string', 'min:5', 'max:500'],
        ], ['restrictReason.required' => 'دلیل محدودیت را بنویسید.'], ['restrictDays' => 'مدت', 'restrictReason' => 'دلیل']);

        $this->guarded(function () use ($moderation) {
            $moderation->restrict($this->user(), RestrictionType::from($this->restrictType), $this->restrictReason,
                $this->restrictDays === '' ? null : (int) $this->restrictDays, Auth::user(), $this->linkedReport());
            $this->notice = 'محدودیت اعمال شد و به عضو اطلاع داده شد.';
        });
        $this->reset('showRestrict', 'restrictReason');
    }

    public function liftRestriction(int $id, ModerationService $moderation): void
    {
        $restriction = MemberRestriction::where('user_id', $this->userId)->find($id) ?? abort(404);
        $this->guarded(function () use ($moderation, $restriction) {
            $moderation->lift($restriction, Auth::user());
            $this->notice = 'محدودیت برداشته شد.';
        });
    }

    private function linkedReport(): ?Report
    {
        return $this->reportId ? Report::where('reported_user_id', $this->userId)->find($this->reportId) : null;
    }

    private function validateReason(): void
    {
        $this->validate(['identityReason' => ['required', 'string', 'min:5', 'max:500']], [
            'identityReason.required' => 'دلیل را بنویسید.',
            'identityReason.min' => 'دلیل را کامل‌تر بنویسید.',
        ]);
    }

    /** Runs on every request, including Livewire updates. */
    public function boot(): void
    {
        abort_unless(auth()->user()?->can('members.view'), 403);
    }

    public function render()
    {
        $user = $this->user()->load('roles');
        $actor = Auth::user();
        $profile = MemberProfile::with(['province', 'city', 'user'])->where('user_id', $user->id)->first();

        return view('admin.users.show', [
            'user' => $user,
            'roleLabels' => config('zaryab-permissions.roles'),
            'assignableRoles' => array_intersect_key(config('zaryab-permissions.roles'), array_flip(config('zaryab-permissions.staff_roles'))),
            'canSuspend' => $actor->can('members.suspend') && ! $user->is($actor) && (! $user->isStaff() || $actor->hasRole('super_admin')),
            'canAssignRoles' => $actor->can('roles.assign'),
            'history' => $actor->can('audit.view')
                ? AuditLog::with('actor')
                    ->where(fn ($q) => $q->where(['subject_type' => 'user', 'subject_id' => $user->id])->orWhere('actor_id', $user->id))
                    ->latest('id')->limit(15)->get()
                : collect(),
            'consents' => $user->consents()->with('document')->get(),
            'profile' => $profile,
            'money' => $user->isMember() && ($actor->can('payments.view') || $actor->can('membership.manage')) ? [
                'active' => app(MembershipService::class)->isActive($user->id),
                'endsAt' => app(MembershipService::class)->endsAt($user->id),
                'balance' => app(WalletLedger::class)->balance($user->id),
            ] : null,
            'credits' => $actor->can('credits.view') && $user->isMember() ? [
                'available' => app(CreditLedger::class)->available($user->id),
                'transactions' => CreditTransaction::with('actor')->whereHas('account', fn ($q) => $q->where('user_id', $user->id))->latest('id')->limit(8)->get(),
            ] : null,
            'missing' => $profile ? app(ProfileService::class)->missing($profile) : [],
            'currentPhoto' => app(PhotoService::class)->current($user),
            'pendingPhoto' => app(PhotoService::class)->pending($user),
            'identity' => $actor->can('identity.view') ? app(IdentityVerificationService::class)->states($user) : null,
            'identityProviders' => [
                'A' => app(IdentityVerificationService::class)->adminProvider(VerificationService::A),
                'B' => app(IdentityVerificationService::class)->adminProvider(VerificationService::B),
            ],
            'canRestrict' => $actor->can('members.restrict') && $user->isMember() && ! $user->is($actor) && (! $user->isStaff() || $actor->hasRole('super_admin')),
            'restrictionTypes' => RestrictionType::cases(),
            'restrictions' => $user->isMember() && ($actor->can('members.restrict') || $actor->can('reports.view'))
                ? MemberRestriction::with(['creator', 'lifter'])->where('user_id', $user->id)->latest('id')->limit(10)->get() : collect(),
            'warnings' => $user->isMember() && ($actor->can('members.restrict') || $actor->can('reports.view'))
                ? MemberWarning::with('issuer')->where('user_id', $user->id)->latest('id')->limit(10)->get() : collect(),
            'linkedReport' => $this->linkedReport(),
            'identityAttempts' => $actor->can('identity.view')
                ? IdentityVerificationAttempt::with('actor')->where('user_id', $user->id)->latest('id')->limit(10)->get()
                : collect(),
        ])->title($user->fullName());
    }

    private function user(): User
    {
        return User::findOrFail($this->userId);
    }

    /** Runs a service call and turns authorization/business errors into a notice. */
    private function guarded(callable $action): void
    {
        $this->notice = null;
        $this->noticeTone = 'success';

        try {
            $action();
        } catch (AuthorizationException) {
            $this->noticeTone = 'danger';
            $this->notice = 'شما اجازه این کار را ندارید.';
        } catch (IdentityActionRefused $e) {
            $this->noticeTone = 'danger';
            $this->notice = $e->userMessage();
        } catch (InvalidArgumentException $e) {
            $this->noticeTone = 'danger';
            $this->notice = match ($e->getMessage()) {
                'You cannot remove your own super admin role.' => 'نمی‌توانید نقش مدیر ارشد را از خودتان بگیرید.',
                'At least one super admin must remain.' => 'دست‌کم یک مدیر ارشد باید باقی بماند.',
                default => 'درخواست معتبر نیست.',
            };
        }
    }
}
