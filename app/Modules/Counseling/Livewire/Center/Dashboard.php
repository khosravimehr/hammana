<?php

namespace App\Modules\Counseling\Livewire\Center;

use App\Modules\Counseling\Enums\AppointmentStatus;
use App\Modules\Counseling\Enums\ApprovalStatus;
use App\Modules\Counseling\Livewire\Concerns\WorksInCenter;
use App\Modules\Counseling\Models\CounselingAppointment;
use App\Modules\Counseling\Models\Counselor;
use App\Modules\Counseling\Services\CenterAccess;
use App\Modules\Counseling\Services\CenterApplications;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** The center's home: application status, what is missing, counselors, bookings and messages. */
#[Layout('components.layouts.app')]
#[Title('پنل مرکز مشاوره')]
class Dashboard extends Component
{
    use WorksInCenter;

    protected function centerLevel(): string
    {
        return 'any';
    }

    public function render(CenterApplications $applications, CenterAccess $access)
    {
        $center = $this->center()->load('events');
        $role = $access->membership(Auth::user())->role;
        $approved = $center->status === ApprovalStatus::Approved;
        $counselors = Counselor::where('counseling_center_id', $center->id)->get(['id', 'status', 'is_active']);

        return view('counseling.center.dashboard', [
            'center' => $center,
            'role' => $role,
            'missing' => $role->managesCenter() && $center->status->isEditable() ? $applications->missing($center) : [],
            'counselorCounts' => [
                'approved' => $counselors->where('status', ApprovalStatus::Approved)->where('is_active', true)->count(),
                'pending' => $counselors->filter(fn ($c) => $c->status->isPending())->count(),
                'attention' => $counselors->filter(fn ($c) => in_array($c->status, [ApprovalStatus::Draft, ApprovalStatus::NeedsInfo, ApprovalStatus::Rejected], true))->count(),
            ],
            'pendingRequests' => CounselingAppointment::where(['counseling_center_id' => $center->id, 'status' => AppointmentStatus::Pending->value])->count(),
            'upcoming' => CounselingAppointment::with('counselor')->where(['counseling_center_id' => $center->id, 'status' => AppointmentStatus::Confirmed->value])
                ->where('starts_at', '>=', now()->startOfDay())->orderBy('starts_at')->limit(6)->get(),
            'messages' => Auth::user()->notifications()->latest()->limit(5)->get(),
        ]);
    }
}
