<?php

namespace Tests\Feature\Counseling;

use App\Modules\Counseling\Enums\AppointmentStatus;
use App\Modules\Counseling\Enums\CenterRole;
use App\Modules\Counseling\Enums\ConsultationMethod as Method;
use App\Modules\Counseling\Livewire\Center\Appointments;
use App\Modules\Counseling\Livewire\Member\MyAppointments;
use App\Modules\Counseling\Services\AppointmentService;
use App\Modules\Counseling\Services\AvailabilityService;
use App\Modules\Counseling\Services\CenterApplications;
use App\Modules\Counseling\Services\CounselorRegistry;
use App\Modules\Counseling\Services\ScheduleService;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Livewire\Livewire;
use Tests\TestCase;

class BookingsTest extends TestCase
{
    use BuildsCounseling;

    private function refused(string $reason, callable $action): void
    {
        try {
            $action();
            $this->fail('Expected '.$reason);
        } catch (InvalidArgumentException $exception) {
            $this->assertSame($reason, $exception->getMessage());
        }
    }

    public function test_member_discovery_booking_and_center_calendar(): void
    {
        $start = $this->freezeClock()->addDays(3)->setTime(10, 0);
        $center = $this->approvedCenter();
        $person = $this->bookableCounselor($center);
        $member = $this->member();
        $this->actingAs($member)->get(route('counseling'))->assertOk()->assertSee($center->name);
        $this->get(route('counseling.center', $center))->assertOk()->assertSee($person->last_name);
        Livewire::test(\App\Modules\Counseling\Livewire\Member\CounselorBooking::class, ['counselor' => $person->id])
            ->set('method', 'online')->set('topic', 'other')
            ->call('pickDay', $start->toDateString())->call('pickSlot', $start->toDateTimeString())
            ->assertSee('مدیر مرکز برای هماهنگی نوبت')->assertSee($member->mobile)
            ->call('book')->assertHasNoErrors()->assertRedirect(route('counseling.appointments'));
        $booking = \App\Modules\Counseling\Models\CounselingAppointment::sole();
        Livewire::test(MyAppointments::class)->assertSee('توقف نمایش شماره تماس')->assertSee($member->mobile);
        Livewire::actingAs($this->ownerOf($center))->test(\App\Modules\Counseling\Livewire\Center\Appointments::class)
            ->assertSee('tel:'.$member->mobile)->call('confirm', $booking->id)
            ->set('tab', 'upcoming')->assertSee('tel:'.$member->mobile)
            ->set('tab', 'calendar')->assertHasNoErrors();
        $this->assertSame(AppointmentStatus::Confirmed, $booking->refresh()->status);
        $this->expectException(ValidationException::class);
        app(ScheduleService::class)->addException($center, $person, [
            'kind' => 'closed', 'starts_at' => $start->toDateTimeString(), 'ends_at' => $start->addHour()->toDateTimeString(),
        ], $this->ownerOf($center));
    }

    public function test_booking_contact_is_scoped_revocable_and_hidden_for_earlier_bookings(): void
    {
        $start = $this->freezeClock()->addDays(3)->setTime(10, 0);
        $center = $this->approvedCenter();
        $member = $this->member();
        $manager = $this->centerAccount($center, CenterRole::Manager);
        $booking = app(AppointmentService::class)->book($member, $this->bookableCounselor($center), Method::Online, $start, null, null);
        Livewire::actingAs($manager)->test(Appointments::class)->assertDontSee($member->mobile);
        $this->assertThrows(
            fn () => app(AppointmentService::class)->setContactSharing($this->member(), $booking->id, true),
            \Illuminate\Database\Eloquent\ModelNotFoundException::class,
        );
        Livewire::actingAs($member)->test(MyAppointments::class)->call('setContactSharing', $booking->id, true)->assertHasNoErrors();
        Livewire::actingAs($manager)->test(Appointments::class)->assertSee('tel:'.$member->mobile);
        Livewire::actingAs($this->centerAccount($center, CenterRole::Staff))->test(Appointments::class)->assertDontSee($member->mobile);
        Livewire::actingAs($this->ownerOf($this->approvedCenter('مرکز دیگر')))->test(Appointments::class)->assertDontSee($member->mobile);
        Livewire::actingAs($member)->test(MyAppointments::class)->call('setContactSharing', $booking->id, false)->assertHasNoErrors();
        Livewire::actingAs($manager)->test(Appointments::class)->assertDontSee($member->mobile);
        $service = app(AppointmentService::class);
        $service->setContactSharing($member, $booking->id, true);
        $service->confirm($booking, $manager);
        $this->travelTo($booking->refresh()->ends_at->copy()->addMinute());
        Livewire::actingAs($manager)->test(Appointments::class)->set('tab', 'past')
            ->assertSee($member->fullName())->assertDontSee($member->mobile);
    }

    public function test_revoking_case_access_or_cancelling_hides_contact(): void
    {
        $start = $this->freezeClock()->addDays(3)->setTime(10, 0);
        $center = $this->approvedCenter();
        $member = $this->member();
        $service = app(AppointmentService::class);
        $booking = $service->book($member, $this->bookableCounselor($center), Method::Online, $start, null, null, ['profile'], true);
        $owner = $this->ownerOf($center);
        $this->assertTrue($service->canSeeContact($owner, $booking));
        Livewire::actingAs($member)->test(MyAppointments::class)->call('revoke', $booking->counseling_case_id);
        $this->assertFalse($service->canSeeContact($owner, $booking->refresh()));
        $service->setContactSharing($member, $booking->id, true);
        $service->cancelByMember($booking, $member, 'تغییر برنامه');
        $this->assertFalse($service->canSeeContact($owner, $booking->refresh()));
    }

    public function test_member_overlap_on_reschedule_leaves_the_original_slot_intact(): void
    {
        $start = $this->freezeClock()->addDays(3)->setTime(10, 0);
        $center = $this->approvedCenter();
        $member = $this->member();
        $service = app(AppointmentService::class);
        $service->book($member, $this->bookableCounselor($center), Method::Online, $start, null, null);
        $other = $this->bookableCounselor($center);
        $booking = $service->book($member, $other, Method::InPerson, $start->addDay()->utc(), null, null);
        $this->refused('overlap', fn () => $service->reschedule($booking, $this->ownerOf($center), $start));
        $this->assertTrue($booking->refresh()->starts_at->equalTo($start->addDay()));
    }

    public function test_overnight_extra_hours_keep_their_cadence_and_respect_tomorrows_closure(): void
    {
        $start = $this->freezeClock()->addDays(3)->setTime(23, 30);
        $center = $this->approvedCenter();
        $owner = $this->ownerOf($center);
        $person = $this->bookableCounselor($center);
        $schedule = app(ScheduleService::class);
        $slots = app(AvailabilityService::class);
        $schedule->addException($center, $person, [
            'kind' => 'extra', 'methods' => ['online'], 'starts_at' => $start->toDateTimeString(),
            'ends_at' => $start->addHours(3)->toDateTimeString(),
        ], $owner);
        $this->assertTrue($slots->isAvailable($person, Method::Online, $start));
        $this->assertFalse($slots->isAvailable($person, Method::InPerson, $start));
        $this->assertFalse($slots->isAvailable($person, Method::Online, $start->addMinutes(30)));
        $this->assertTrue($slots->isAvailable($person, Method::Online, $start->addHour()->utc()));
        $schedule->addException($center, null, [
            'kind' => 'closed', 'starts_at' => $start->addMinutes(30)->toDateTimeString(),
            'ends_at' => $start->addMinutes(45)->toDateTimeString(),
        ], $owner);
        $this->assertFalse($slots->isAvailable($person, Method::Online, $start));
        $this->assertTrue($slots->isAvailable($person, Method::Online, $start->addHour()));
        $this->refused('slot', fn () => app(AppointmentService::class)->book(
            $this->member(), $person, Method::Online, $start, null, null
        ));
    }

    public function test_overlapping_extra_hours_extend_the_weekly_grid_without_duplicate_starts(): void
    {
        $day = $this->freezeClock()->addDays(3);
        $center = $this->approvedCenter();
        $person = $this->bookableCounselor($center);
        app(ScheduleService::class)->addException($center, $person, [
            'kind' => 'extra', 'methods' => ['online'],
            'starts_at' => $day->setTime(12, 30)->toDateTimeString(),
            'ends_at' => $day->setTime(14, 0)->toDateTimeString(),
        ], $this->ownerOf($center));
        $slots = app(AvailabilityService::class)->slotsOn($person, Method::Online, $day);
        $this->assertSame(['09:00', '10:00', '11:00', '12:00', '13:00'], array_map(fn ($t) => $t->format('H:i'), $slots));
    }

    public function test_discovery_matches_location_specialty_and_hours_for_the_selected_method(): void
    {
        $day = $this->freezeClock()->addDays(3);
        $center = $this->approvedCenter();
        $person = $this->bookableCounselor($center);
        $person->availabilities()->update(['methods' => json_encode(['in_person'])]);
        $page = Livewire::actingAs($this->member())->test(\App\Modules\Counseling\Livewire\CounselingPage::class)
            ->set('province', (string) $center->city->province_id)->set('city', (string) $center->city_id)
            ->set('specialty', 'pre_marriage')->set('method', 'in_person')->assertSee($center->name)
            ->set('method', 'online')->assertDontSee($center->name);
        app(ScheduleService::class)->addException($center, $person, [
            'kind' => 'extra', 'methods' => ['online'], 'starts_at' => $day->setTime(16, 0)->toDateTimeString(),
            'ends_at' => $day->setTime(18, 0)->toDateTimeString(),
        ], $this->ownerOf($center));
        $page->call('$refresh')->assertSee($center->name)
            ->set('specialty', 'couples')->assertDontSee($center->name);
    }

    public function test_schedule_breaks_holidays_and_overlap(): void
    {
        $day = $this->freezeClock()->addDays(3);
        $center = $this->approvedCenter();
        $owner = $this->ownerOf($center);
        $person = $this->bookableCounselor($center);
        $schedule = app(ScheduleService::class);
        $schedule->saveMethod($person, Method::InPerson, [
            'is_enabled' => true, 'session_minutes' => 40, 'buffer_minutes' => 20, 'location_mode' => 'center',
        ], $owner);
        $slots = app(AvailabilityService::class);
        $this->assertSame(['09:00', '10:00', '11:00', '12:00'], array_map(fn ($t) => $t->format('H:i'), $slots->slotsOn($person, Method::InPerson, $day)));
        $schedule->addException($center, null, [
            'kind' => 'closed', 'starts_at' => $day->startOfDay()->toDateTimeString(), 'ends_at' => $day->endOfDay()->toDateTimeString(),
        ], $owner);
        $this->assertSame([], $slots->slotsOn($person, Method::InPerson, $day));
        $this->expectException(ValidationException::class);
        $schedule->addAvailability($person, ['weekday' => 0, 'starts_at' => '12:30', 'ends_at' => '14:00', 'methods' => ['online']], $owner);
    }

    public function test_cross_method_reservation_meeting_privacy_and_cancellation(): void
    {
        $start = $this->freezeClock()->addDays(3)->setTime(9, 0);
        $center = $this->approvedCenter();
        $person = $this->bookableCounselor($center);
        $member = $this->member();
        $service = app(AppointmentService::class);
        $booking = $service->book($member, $person, Method::Online, $start, null, null);
        $this->assertNull($booking->meeting_link);
        $this->refused('slot', fn () => $service->book($this->member(), $person, Method::InPerson, $start, null, null));
        $service->confirm($booking, $this->ownerOf($center));
        $this->assertNotNull($booking->meeting_link);
        $this->actingAs($this->member())->get(route('counseling.appointments'))->assertOk()->assertDontSee($booking->meeting_link);
        Livewire::actingAs($member)->test(MyAppointments::class)->assertSee($booking->meeting_link)
            ->call('askCancel', $booking->id)->call('cancel')->assertHasNoErrors();
        $this->assertSame(AppointmentStatus::Cancelled, $booking->refresh()->status);
        $this->assertTrue(app(AvailabilityService::class)->isAvailable($person, Method::Online, $start));
    }

    public function test_suspension_retains_confirmations_and_blocks_stale_requests(): void
    {
        $start = $this->freezeClock()->addDays(2)->setTime(9, 0);
        $center = $this->approvedCenter();
        $owner = $this->ownerOf($center);
        $person = $this->bookableCounselor($center);
        $person->load('center', 'methods');
        $member = $this->member();
        $admin = $this->staff('super_admin');
        $service = app(AppointmentService::class);
        $booked = $service->book($member, $person, Method::Online, $start, null, null);
        $service->confirm($booked, $owner);
        $pending = $service->book($member, $person, Method::Online, $start->addDay(), null, null);
        app(CenterApplications::class)->decide($center, 'suspend', $admin, 'بررسی');
        $this->assertSame(AppointmentStatus::Confirmed, $booked->refresh()->status);
        $this->assertTrue($member->notifications()->get()->contains(fn ($n) => str_contains($n->data['message'], 'تعلیق')));
        $this->refused('counselor', fn () => $service->confirm($pending, $owner));
        $this->refused('counselor', fn () => $service->book($member, $person, Method::Online, $start->addDays(2), null, null));
        app(CenterApplications::class)->decide($center, 'reactivate', $admin);
        app(CounselorRegistry::class)->decide($person->fresh(), 'suspend', $admin, 'بررسی');
        $this->refused('counselor', fn () => $service->confirm($pending, $owner));
        $this->travelTo($pending->starts_at->addMinute());
        $this->assertSame(1, $service->expirePending());
        $this->assertSame(0, $service->expirePending());
        $this->assertNull($pending->refresh()->active_slot);
    }
}
