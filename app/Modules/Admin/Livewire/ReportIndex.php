<?php

namespace App\Modules\Admin\Livewire;

use App\Modules\Moderation\Enums\ReportStatus;
use App\Modules\Moderation\Models\Report;
use App\Modules\Moderation\Services\ReportService;
use App\Support\Livewire\WithZaryabPagination;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Layout('components.layouts.admin')]
#[Title('گزارش‌های تخلف')]
class ReportIndex extends Component
{
    use WithZaryabPagination;

    #[Url(except: 'open')]
    public string $status = 'open';

    #[Locked]
    public ?int $openId = null;

    public bool $showReport = false;

    public string $note = '';

    #[Locked]
    public ?string $notice = null;

    public function boot(): void
    {
        abort_unless(auth()->user()?->can('reports.view'), 403);
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    public function open(int $id): void
    {
        $this->openId = Report::findOrFail($id)->id;
        $this->note = '';
        $this->resetValidation();
        $this->showReport = true;
    }

    public function close(string $outcome, ReportService $reports): void
    {
        abort_unless(Auth::user()->can('reports.handle'), 403);
        $status = ReportStatus::tryFrom($outcome);
        abort_if($status === null || $status === ReportStatus::Open, 422);

        $this->validate(['note' => ['required', 'string', 'min:3', 'max:1000']], ['note.required' => 'نتیجه بررسی را بنویسید.']);

        try {
            $reports->close(Report::findOrFail($this->openId), $status, Auth::user(), $this->note);
        } catch (\InvalidArgumentException) {
            $this->addError('note', 'این گزارش قبلاً بسته شده است.');

            return;
        }

        $this->reset('showReport', 'note', 'openId');
        $this->notice = $status === ReportStatus::Resolved ? 'گزارش با نتیجه «رسیدگی شد» بسته شد.' : 'گزارش رد شد.';
    }

    public function render()
    {
        $reports = Report::with(['reporter', 'reported', 'handler'])
            ->when(ReportStatus::tryFrom($this->status), fn ($q, $s) => $q->where('status', $s->value))
            ->latest('id')->paginate(20);

        $current = $this->openId ? Report::with(['reporter', 'reported', 'handler'])->find($this->openId) : null;

        return view('admin.reports', [
            'reports' => $reports,
            'current' => $current,
            'previousAgainst' => $current ? Report::where('reported_user_id', $current->reported_user_id)->where('id', '!=', $current->id)->count() : 0,
            'statuses' => ReportStatus::cases(),
            'openCount' => Report::where('status', 'open')->count(),
        ]);
    }
}
