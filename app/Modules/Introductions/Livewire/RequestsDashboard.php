<?php

namespace App\Modules\Introductions\Livewire;

use App\Modules\Introductions\Enums\IntroductionStatus as S;
use App\Modules\Introductions\Exceptions\IntroductionRefused;
use App\Modules\Introductions\Models\IntroductionRequest;
use App\Modules\Introductions\Services\IntroductionService;
use App\Modules\Matching\Services\DiscoveryService;
use App\Modules\Membership\Services\CreditLedger;
use App\Support\Livewire\WithZaryabPagination;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('درخواست‌های آشنایی')]
class RequestsDashboard extends Component
{
    use WithZaryabPagination;

    public const TABS = [
        'incoming' => 'دریافتی',
        'outgoing' => 'ارسالی',
        'accepted' => 'آشنایی‌های فعال',
        'rejected' => 'پذیرفته‌نشده',
        'expired' => 'منقضی',
        'cancelled' => 'لغوشده',
        'ended' => 'پایان‌یافته',
    ];

    #[Url(except: 'incoming')]
    public string $tab = 'incoming';

    #[Locked]
    public ?string $notice = null;

    #[Locked]
    public string $noticeTone = 'success';

    public function updatedTab(): void
    {
        $this->resetPage();
        $this->notice = null;
    }

    public function accept(int $id, IntroductionService $s): void
    {
        $this->act(fn () => $s->accept($this->mine($id), Auth::user()), 'درخواست را پذیرفتید و آشنایی شما آغاز شد.');
    }

    public function reject(int $id, IntroductionService $s): void
    {
        $this->act(fn () => $s->reject($this->mine($id), Auth::user()), 'درخواست را نپذیرفتید.');
    }

    public function cancel(int $id, IntroductionService $s): void
    {
        $this->act(fn () => $s->cancel($this->mine($id), Auth::user()), 'درخواست لغو شد و اعتبار آن برگشت.');
    }

    public function withdraw(int $id, IntroductionService $s): void
    {
        $this->act(fn () => $s->withdraw($this->mine($id), Auth::user()), 'آشنایی پایان یافت.');
    }

    public function render(DiscoveryService $discovery, CreditLedger $ledger)
    {
        $me = Auth::id();
        $tab = array_key_exists($this->tab, self::TABS) ? $this->tab : 'incoming';

        $requests = $this->query($tab, $me)->latest('id')->paginate(10);
        $otherIds = $requests->getCollection()->map(fn ($r) => $r->otherParty($me))->unique()->values()->all();
        $cards = collect($discovery->cards(Auth::user(), $otherIds, []))->keyBy(fn ($c) => $c['profile']->user_id);

        $counts = [];
        foreach (array_keys(self::TABS) as $key) {
            $counts[$key] = in_array($key, ['incoming', 'outgoing', 'accepted'], true) ? $this->query($key, $me)->count() : null;
        }

        return view('introductions.dashboard', [
            'requests' => $requests,
            'cards' => $cards,
            'tabs' => self::TABS,
            'counts' => $counts,
            'credits' => $ledger->available($me),
            'me' => $me,
        ]);
    }

    private function query(string $tab, int $me): Builder
    {
        $q = IntroductionRequest::query();

        return match ($tab) {
            'incoming' => $q->where('recipient_id', $me)->where('status', S::Pending->value),
            'outgoing' => $q->where('sender_id', $me)->where('status', S::Pending->value),
            'accepted' => $q->where(fn ($w) => $w->where('sender_id', $me)->orWhere('recipient_id', $me))->where('status', S::Accepted->value),
            'rejected' => $q->where(fn ($w) => $w->where('sender_id', $me)->orWhere('recipient_id', $me))->where('status', S::Rejected->value),
            'expired' => $q->where(fn ($w) => $w->where('sender_id', $me)->orWhere('recipient_id', $me))->where('status', S::Expired->value),
            'cancelled' => $q->where(fn ($w) => $w->where('sender_id', $me)->orWhere('recipient_id', $me))->where('status', S::Cancelled->value),
            default => $q->where(fn ($w) => $w->where('sender_id', $me)->orWhere('recipient_id', $me))->whereIn('status', [S::Withdrawn->value, S::Closed->value]),
        };
    }

    /** A request this member takes part in (IDOR guard). */
    private function mine(int $id): IntroductionRequest
    {
        $request = IntroductionRequest::findOrFail($id);
        abort_unless($request->involves(Auth::id()), 404);

        return $request;
    }

    private function act(callable $action, string $success): void
    {
        try {
            $action();
            [$this->notice, $this->noticeTone] = [$success, 'success'];
        } catch (IntroductionRefused $e) {
            [$this->notice, $this->noticeTone] = [$e->userMessage(), 'danger'];
        }
    }
}
