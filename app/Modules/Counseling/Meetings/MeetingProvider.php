<?php

namespace App\Modules\Counseling\Meetings;

use App\Modules\Counseling\Models\CounselingAppointment;

/**
 * Creates the online meeting for a confirmed appointment. Implementations (Skyroom, Google
 * Meet, …) are registered per `counselor_methods.online_provider` key in
 * CounselingServiceProvider; the returned link is stored encrypted on the appointment and shown
 * only to its participants.
 */
interface MeetingProvider
{
    public function meetingLink(CounselingAppointment $appointment): ?string;
}
