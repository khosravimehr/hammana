<?php

namespace App\Modules\Matching\Livewire;

use App\Models\User;
use App\Modules\Introductions\Enums\IntroductionStatus;
use App\Modules\Introductions\Exceptions\IntroductionRefused;
use App\Modules\Introductions\Models\IntroductionRequest;
use App\Modules\Introductions\Services\IntroductionService;
use App\Modules\Matching\Assessment\AssessmentService;
use App\Modules\Matching\Services\CompatibilityService;
use App\Modules\Matching\Services\DiscoveryService;
use App\Modules\Members\Models\MemberProfile;
use App\Modules\Members\Models\ProfileAttribute;
use App\Modules\Members\Models\ProfileAttributeValue;
use App\Modules\Members\Services\RelationshipService;
use App\Modules\Membership\Services\CreditLedger;
use App\Modules\Moderation\Enums\ReportCategory;
use App\Modules\Moderation\Services\ReportService;
use App\Modules\Questionnaires\Services\AnswerPresenter;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Another member's profile, as permitted by visibility rules. Not found when not viewable. */
#[Layout('components.layouts.app')]
class MemberProfileView extends Component
{
    #[Locked]
    public string $publicId;

    public bool $showReport = false;

    public bool $showBlock = false;

    public string $category = '';

    public string $description = '';

    #[Locked]
    public ?string $notice = null;

    #[Locked]
    public string $noticeTone = 'success';

    public function mount(MemberProfile $profile): void
    {
        $this->publicId = $profile->public_id;
        $this->target(); // 404 early when not viewable
    }

    public bool $showSend = false;

    public bool $showWithdraw = false;

    // ── Introduction actions (rules live in IntroductionService) ──────────

    public function sendRequest(IntroductionService $introductions): void
    {
        $this->showSend = false;
        $this->introductionAction(function () use ($introductions) {
            $result = $introductions->send(Auth::user(), $this->target());

            return $result['mutual']
                ? 'این عضو پیش‌تر برای شما درخواست فرستاده بود؛ درخواست او پذیرفته شد و آشنایی شما آغاز شد.'
                : 'درخواست آشنایی ارسال شد و یک اعتبار از حساب شما کم شد. اگر تا پایان مهلت پاسخی نیاید، اعتبار برمی‌گردد.';
        });
    }

    public function cancelRequest(IntroductionService $introductions): void
    {
        $this->introductionAction(fn () => $introductions->cancel($this->activeRequest(), Auth::user()) ? 'درخواست لغو شد و اعتبار آن به حساب شما برگشت.' : null);
    }

    public function acceptRequest(IntroductionService $introductions): void
    {
        $this->introductionAction(fn () => $introductions->accept($this->activeRequest(), Auth::user()) ? 'درخواست را پذیرفتید و آشنایی شما آغاز شد.' : null);
    }

    public function rejectRequest(IntroductionService $introductions): void
    {
        $this->introductionAction(fn () => $introductions->reject($this->activeRequest(), Auth::user()) ? 'درخواست را نپذیرفتید. این تصمیم محترمانه به فرستنده اعلام می‌شود.' : null);
    }

    public function withdrawRequest(IntroductionService $introductions): void
    {
        $this->showWithdraw = false;
        $this->introductionAction(fn () => $introductions->withdraw($this->activeRequest(), Auth::user()) ? 'آشنایی پایان یافت.' : null);
    }

    private function activeRequest(): IntroductionRequest
    {
        return app(IntroductionService::class)->activeBetween(Auth::id(), $this->target()->id)
            ?? throw new IntroductionRefused('not_pending');
    }

    private function introductionAction(callable $action): void
    {
        try {
            $this->flash((string) $action());
        } catch (IntroductionRefused $e) {
            $this->flash($e->userMessage(), 'danger');
        }
    }

    public function toggleFavorite(RelationshipService $relationships): void
    {
        $now = $relationships->toggleFavorite(Auth::user(), $this->target()->id);
        $this->flash($now ? 'به علاقه‌مندی‌ها اضافه شد.' : 'از علاقه‌مندی‌ها حذف شد.');
    }

    public function block(RelationshipService $relationships)
    {
        $relationships->block(Auth::user(), $this->target()->id);
        session()->flash('status', 'این عضو مسدود شد و دیگر شما را نمی‌بیند. می‌توانید از «علاقه‌مندی‌ها» مسدودسازی را بردارید.');

        return $this->redirect(route('discover'));
    }

    public function report(ReportService $reports): void
    {
        $this->validate([
            'category' => ['required', Rule::enum(ReportCategory::class)],
            'description' => ['nullable', 'string', 'max:1000'],
        ], ['category.required' => 'نوع گزارش را انتخاب کنید.']);

        try {
            $reports->file(Auth::user(), $this->target(), ReportCategory::from($this->category), $this->description);
        } catch (InvalidArgumentException) {
            $this->reset('showReport');
            $this->flash('تعداد گزارش‌های امروز شما به سقف رسیده است. اگر موضوع فوری است با پشتیبانی تماس بگیرید.', 'warning');

            return;
        }

        $this->reset('showReport', 'category', 'description');
        $this->flash('گزارش شما ثبت شد و کارشناسان بررسی می‌کنند. هویت شما به این عضو اعلام نمی‌شود.');
    }

    public function render(DiscoveryService $discovery, CompatibilityService $compatibility, RelationshipService $relationships)
    {
        $viewer = Auth::user();
        $target = $this->target();
        $card = $discovery->cards($viewer, [$target->id], [$target->id => $compatibility->forPair($viewer, $target)])[0];
        $profile = $card['profile'];

        $attributeValues = ProfileAttributeValue::where('user_id', $target->id)->pluck('value', 'profile_attribute_id');
        $attributes = ProfileAttribute::active()->where('visible_to_members', true)->get()
            ->filter(fn ($a) => $attributeValues->has($a->id))
            ->map(fn ($a) => [$a->label, $a->display($attributeValues[$a->id])])->values()->all();

        $intro = $this->introductionState($viewer, $target);
        $accepted = $intro['request']?->status === IntroductionStatus::Accepted;
        // Accepted introductions also see the answers the member chose to share.
        $answers = app(AnswerPresenter::class)->visibleTo($target->id, $accepted ? 'shared' : 'profile');
        $assessment = app(AssessmentService::class);
        $report = $assessment->present($assessment->report($viewer, $target), $viewer);

        return view('matching.member-profile', [
            'card' => $card,
            'profile' => $profile,
            'attributes' => $attributes,
            'answers' => $answers,
            'categories' => ReportCategory::cases(),
            'intro' => $intro,
            'report' => $report,
            'accepted' => $accepted,
        ])->title($profile->user->first_name);
    }

    /** @return array{request: ?IntroductionRequest, role: ?string, blocker: ?IntroductionRefused, credits: int} */
    private function introductionState(User $viewer, User $target): array
    {
        $introductions = app(IntroductionService::class);
        $request = $introductions->activeBetween($viewer->id, $target->id);

        return [
            'request' => $request,
            'role' => $request ? ($request->sender_id === $viewer->id ? 'sender' : 'recipient') : null,
            'blocker' => $request ? null : $introductions->sendBlocker($viewer, $target),
            'credits' => app(CreditLedger::class)->available($viewer->id),
        ];
    }

    private function target(): User
    {
        $profile = MemberProfile::with('user')->where('public_id', $this->publicId)->first();
        abort_if($profile === null || ! app(DiscoveryService::class)->canView(Auth::user(), $profile->user), 404);

        return $profile->user;
    }

    private function flash(string $message, string $tone = 'success'): void
    {
        $this->notice = $message;
        $this->noticeTone = $tone;
    }
}
