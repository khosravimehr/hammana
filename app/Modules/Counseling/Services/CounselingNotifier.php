<?php

namespace App\Modules\Counseling\Services;

use App\Models\User;
use App\Modules\Counseling\Models\CounselingAppointment;
use App\Modules\Notifications\Notifications\MemberNotice;
use App\Modules\Notifications\Services\SmsService;
use Illuminate\Support\Collection;

/**
 * Counseling notifications: in-app notices (MemberNotice) plus SMS templates. Messages name
 * the center or counselor at most; they never contain documents, notes or meeting links.
 */
class CounselingNotifier
{
    public function __construct(private readonly SmsService $sms, private readonly CenterAccess $access) {}

    /** Admins who may review applications. */
    public function reviewers(string $message, string $url): void
    {
        User::permission('counseling.review')->where('status', 'active')->get()
            ->each(fn (User $u) => $u->notify(new MemberNotice('counseling', $message, $url)));
    }

    /** Owners and managers of a center, with an optional SMS template. */
    public function centerManagers(int $centerId, string $message, string $url, ?string $sms = null): void
    {
        $this->send($this->access->managers($centerId), $message, $url, $sms);
    }

    /** Existing confirmations are retained until an explicit decision by the center. */
    public function suspension(int $centerId, ?int $counselorId = null): void
    {
        CounselingAppointment::where('counseling_center_id', $centerId)
            ->when($counselorId, fn ($query) => $query->where('counselor_id', $counselorId))
            ->where('status', 'confirmed')->where('starts_at', '>=', now())
            ->eachById(function (CounselingAppointment $appointment) {
                $this->bookingHandlers($appointment, "به دلیل تعلیق، وضعیت جلسه تأییدشده {$appointment->when()} را بررسی و با عضو هماهنگ کنید.");
                $this->member($appointment, "به دلیل تعلیق ارائه‌دهنده، جلسه {$appointment->when()} نیاز به پیگیری دارد. نوبت لغو نشده است. پیش از مراجعه با مرکز هماهنگ کنید.");
            });
    }

    /** Everyone who handles bookings for the center (incl. reception), plus the counselor's own account. */
    public function bookingHandlers(CounselingAppointment $appointment, string $message, ?string $sms = null): void
    {
        $users = User::whereIn('id', \App\Modules\Counseling\Models\CenterUser::where('counseling_center_id', $appointment->counseling_center_id)->select('user_id'))->get();
        if ($appointment->counselor->user_id) {
            $users->push($appointment->counselor->user);
        }
        $users = $users->filter()->unique('id');
        $users->each(fn (User $u) => $u->notify(new MemberNotice('counseling', $message, $u->hasRole('center_manager') ? route('center.appointments') : route('counselor.index'))));
        if ($sms) {
            $this->access->managers($appointment->counseling_center_id)
                ->each(fn (User $u) => $this->sms->sendTemplate($u->mobile, $sms, [], $u->id));
        }
    }

    public function member(CounselingAppointment $appointment, string $message): void
    {
        $member = $appointment->member;
        $member->notify(new MemberNotice('counseling', $message, route('counseling.appointments')));
        $this->sms->sendTemplate($member->mobile, 'appointment_update', [], $member->id);
    }

    private function send(Collection $users, string $message, string $url, ?string $sms): void
    {
        foreach ($users as $user) {
            $user->notify(new MemberNotice('counseling', $message, $url));
            if ($sms) {
                $this->sms->sendTemplate($user->mobile, $sms, [], $user->id);
            }
        }
    }
}
