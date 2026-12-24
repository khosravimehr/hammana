<?php

namespace App\Modules\Counseling\Livewire;

use App\Modules\Counseling\Enums\AppointmentStatus;
use App\Modules\Counseling\Models\CounselingAppointment;
use App\Modules\Counseling\Services\CenterAccess;
use App\Modules\Counseling\Services\CounselingService;
use App\Support\Livewire\WithZaryabPagination;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Cases this user may see (center managers: their center's; counselors: their own, with the
 * member's consent) and, for counselors, their upcoming sessions. No member search, by design.
 */
#[Layout('components.layouts.app')]
#[Title('پرونده‌های مشاوره')]
class CounselorWorkspace extends Component
{
    use WithZaryabPagination;

    public function render(CounselingService $counseling, CenterAccess $access)
    {
        $user = Auth::user();
        $membership = $access->membership($user);
        $counselor = $counseling->counselorFor($user);
        $center = $membership?->center ?? $counselor?->center;

        return view('counseling.workspace', [
            'center' => $center,
            'roleLabel' => $membership ? $membership->role->label() : ($counselor ? 'مشاور' : null),
            'manager' => (bool) $membership?->role->managesCenter(),
            'cases' => $center ? $counseling->casesFor($user)->latest('id')->paginate(20) : null,
            'sessions' => $counselor ? CounselingAppointment::with('member')->where('counselor_id', $counselor->id)
                ->where('status', AppointmentStatus::Confirmed->value)->where('ends_at', '>=', now())->orderBy('starts_at')->limit(10)->get() : collect(),
        ]);
    }
}
