<?php

namespace App\Modules\Counseling\Meetings;

use App\Modules\Counseling\Enums\ConsultationMethod;
use App\Modules\Counseling\Models\CounselingAppointment;

/** Resolves the provider configured for the appointment's counselor. */
class MeetingProviders
{
    /** @param array<string, class-string<MeetingProvider>> $providers */
    public function __construct(private readonly array $providers = ['link' => StaticLinkProvider::class]) {}

    public function linkFor(CounselingAppointment $appointment): ?string
    {
        if ($appointment->method !== ConsultationMethod::Online) {
            return null;
        }
        $key = $appointment->counselor->methods()->where('method', ConsultationMethod::Online->value)->value('online_provider') ?? 'link';
        $class = $this->providers[$key] ?? $this->providers['link'];

        return app($class)->meetingLink($appointment);
    }
}
