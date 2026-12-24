<?php

namespace App\Modules\Counseling\Meetings;

use App\Modules\Counseling\Enums\ConsultationMethod;
use App\Modules\Counseling\Models\CounselingAppointment;

/** The counselor's own fixed meeting room link (configured by the center). */
class StaticLinkProvider implements MeetingProvider
{
    public function meetingLink(CounselingAppointment $appointment): ?string
    {
        return $appointment->counselor->methods()->where('method', ConsultationMethod::Online->value)->first()?->meeting_link;
    }
}
