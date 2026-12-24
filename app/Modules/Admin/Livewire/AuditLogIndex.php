<?php

namespace App\Modules\Admin\Livewire;

use App\Models\User;
use App\Support\Audit\AuditLog;
use App\Support\Iran\Digits;
use App\Support\Iran\Mobile;
use App\Support\Livewire\WithZaryabPagination;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Layout('components.layouts.admin')]
#[Title('گزارش رخدادها')]
class AuditLogIndex extends Component
{
    use WithZaryabPagination;

    #[Url(except: '')]
    public string $action = '';

    /** Who did it: mobile or user id. */
    #[Url(except: '')]
    public string $actor = '';

    /** Which user it concerns (subject): user id. */
    #[Url(except: '')]
    public string $subject = '';

    #[Url(except: '')]
    public string $days = '';

    public function updated(): void
    {
        $this->resetPage();
    }

    /** Runs on every request, including Livewire updates. */
    public function boot(): void
    {
        abort_unless(auth()->user()?->can('audit.view'), 403);
    }

    public function render()
    {
        $actorId = null;
        $actor = trim(Digits::toLatin($this->actor));
        if ($actor !== '') {
            $mobile = Mobile::normalize($actor);
            $actorId = $mobile !== null ? (User::where('mobile', $mobile)->value('id') ?? 0) : (ctype_digit($actor) ? (int) $actor : 0);
        }
        $subject = trim(Digits::toLatin($this->subject));

        return view('admin.audit', [
            'logs' => AuditLog::with('actor')
                ->when($this->action !== '', fn ($q) => $q->where('action', $this->action))
                ->when($actorId !== null, fn ($q) => $q->where('actor_id', $actorId))
                ->when(ctype_digit($subject), fn ($q) => $q->where(['subject_type' => 'user', 'subject_id' => (int) $subject]))
                ->when(in_array($this->days, ['1', '7', '30', '90'], true), fn ($q) => $q->where('created_at', '>=', now()->subDays((int) $this->days)))
                ->latest('id')
                // The log only grows: no COUNT(*) over the whole table on every page view.
                ->simplePaginate(30),
            'actions' => AuditLog::query()->distinct()->orderBy('action')->pluck('action'),
        ]);
    }
}
