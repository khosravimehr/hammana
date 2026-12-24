<?php

namespace App\Modules\Admin\Livewire;

use App\Modules\Identity\Enums\VerificationService;
use App\Modules\Identity\Enums\VerificationStatus;
use App\Modules\Identity\Models\IdentityVerification;
use App\Support\Livewire\WithZaryabPagination;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Layout('components.layouts.admin')]
#[Title('احراز هویت')]
class IdentityVerificationIndex extends Component
{
    use WithZaryabPagination;

    #[Url(except: '')]
    public string $service = '';

    #[Url(except: '')]
    public string $status = '';

    public function boot(): void
    {
        abort_unless(auth()->user()?->can('identity.view'), 403);
    }

    public function updated(): void
    {
        $this->resetPage();
    }

    public function render()
    {
        $rows = IdentityVerification::query()
            ->with('user')
            ->when(VerificationService::tryFrom($this->service), fn (Builder $q, $s) => $q->where('service', $s->value))
            ->when(VerificationStatus::tryFrom($this->status), fn (Builder $q, $s) => $q->where('status', $s->value))
            ->when($this->status === 'manual_pending', fn (Builder $q) => $q->where('status', 'pending')->where('result_code', 'manual_pending'))
            ->latest('updated_at')
            ->paginate(25);

        $counts = IdentityVerification::query()->toBase()->selectRaw('service, status, count(*) as c')->groupBy('service', 'status')->get()
            ->groupBy('service')->map(fn ($g) => $g->pluck('c', 'status'));

        return view('admin.identity', [
            'rows' => $rows,
            'counts' => $counts,
            'services' => VerificationService::cases(),
            'statuses' => VerificationStatus::cases(),
        ]);
    }
}
