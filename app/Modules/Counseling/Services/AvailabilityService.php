<?php

namespace App\Modules\Counseling\Services;

use App\Modules\Counseling\Enums\AppointmentStatus;
use App\Modules\Counseling\Enums\ConsultationMethod;
use App\Modules\Counseling\Models\CounselingAppointment;
use App\Modules\Counseling\Models\Counselor;
use App\Modules\Counseling\Models\CounselorAvailability;
use App\Modules\Counseling\Models\CounselorScheduleException;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Free appointment slots of a counselor for one consultation method.
 *
 * Working windows = weekly intervals valid on that date that allow the method, plus dated
 * "extra" hours. Slots start at the window start and repeat every session + break; a slot must
 * fit in its window, must not touch a closed period (counselor leave or a center holiday), and
 * must keep the break away from any active appointment of the counselor (either method).
 * Only slots between now + min_advance_hours and the end of day now + max_advance_days are offered.
 * The same computation revalidates a slot when it is booked.
 */
class AvailabilityService
{
    /**
     * @return array<string, list<CarbonImmutable>> 'Y-m-d' => slot starts (only days with slots)
     */
    public function days(Counselor $counselor, ConsultationMethod $method, ?int $days = null, ?int $ignoreAppointmentId = null): array
    {
        $days ??= (int) setting('counseling.max_advance_days');
        $from = CarbonImmutable::today();
        $until = $from->addDays($days + 1);
        $context = $this->context($counselor, $from, $until, $ignoreAppointmentId);

        $out = [];
        for ($d = $from; $d->lt($until); $d = $d->addDay()) {
            $slots = $this->compute($counselor, $method, $d, $context);
            if ($slots !== []) {
                $out[$d->toDateString()] = $slots;
            }
        }

        return $out;
    }

    /** @return list<CarbonImmutable> */
    public function slotsOn(Counselor $counselor, ConsultationMethod $method, CarbonImmutable $date, ?int $ignoreAppointmentId = null): array
    {
        $date = $date->setTimezone(config('app.timezone'))->startOfDay();

        return $this->compute($counselor, $method, $date, $this->context($counselor, $date, $date->addDay(), $ignoreAppointmentId));
    }

    public function isAvailable(Counselor $counselor, ConsultationMethod $method, CarbonImmutable $start, ?int $ignoreAppointmentId = null): bool
    {
        foreach ($this->slotsOn($counselor, $method, $start, $ignoreAppointmentId) as $slot) {
            if ($slot->equalTo($start)) {
                return true;
            }
        }

        return false;
    }

    /** @return array{availabilities: Collection, exceptions: Collection, busy: Collection} */
    private function context(Counselor $counselor, CarbonImmutable $from, CarbonImmutable $until, ?int $ignore): array
    {
        $counselor->loadMissing(['methods', 'availabilities']);

        return [
            'availabilities' => $counselor->availabilities,
            'exceptions' => CounselorScheduleException::where('counseling_center_id', $counselor->counseling_center_id)
                ->where(fn ($q) => $q->whereNull('counselor_id')->orWhere('counselor_id', $counselor->id))
                ->where('starts_at', '<', $until->addDay())->where('ends_at', '>', $from)->get(),
            'busy' => CounselingAppointment::where('counselor_id', $counselor->id)
                ->whereIn('status', [AppointmentStatus::Pending->value, AppointmentStatus::Confirmed->value])
                ->when($ignore, fn ($q) => $q->whereKeyNot($ignore))
                ->where('starts_at', '<', $until->addDay())->where('ends_at', '>', $from->subDay())->get(['starts_at', 'ends_at', 'method']),
        ];
    }

    /** @return list<CarbonImmutable> */
    private function compute(Counselor $counselor, ConsultationMethod $method, CarbonImmutable $date, array $context): array
    {
        $config = $counselor->method($method);
        if (! $counselor->isBookable() || $config === null || ! $config->is_enabled || ! in_array($method, ConsultationMethod::offered(), true)) {
            return [];
        }
        $session = max(5, (int) $config->session_minutes);
        $break = max(0, (int) $config->buffer_minutes);
        $dayEnd = $date->addDay();
        $now = CarbonImmutable::now();
        $earliest = $now->addHours((int) setting('counseling.min_advance_hours'));
        $latest = $now->startOfDay()->addDays((int) setting('counseling.max_advance_days') + 1);

        $windows = [];
        $weekday = CounselorAvailability::weekdayOf($date);
        foreach ($context['availabilities'] as $a) {
            if ($a->weekday !== $weekday || ! $a->allows($method)
                || ($a->effective_from && $a->effective_from->gt($date)) || ($a->effective_until && $a->effective_until->lt($date))) {
                continue;
            }
            $windows[] = [$date->setTimeFromTimeString($a->starts_at), $date->setTimeFromTimeString($a->ends_at)];
        }
        $closed = [];
        foreach ($context['exceptions'] as $e) {
            $start = CarbonImmutable::instance($e->starts_at);
            $end = CarbonImmutable::instance($e->ends_at);
            if ($end->lte($date)) {
                continue;
            }
            if ($e->kind === 'closed') {
                $closed[] = [$start, $end];
            } elseif ($start->lt($dayEnd) && $e->counselor_id === $counselor->id && in_array($method->value, $e->methods ?? [], true)) {
                $windows[] = [$start, $end];
            }
        }
        // Each session reserves its own trailing break, including across methods.
        $busy = $context['busy']->map(function ($booking) use ($counselor, $break) {
            $after = $counselor->method($booking->method)?->buffer_minutes ?? $break;

            return [
                CarbonImmutable::instance($booking->starts_at)->subMinutes($break),
                CarbonImmutable::instance($booking->ends_at)->addMinutes($after),
            ];
        })->all();

        $slots = [];
        // Overlapping hours for the same method must not create competing start grids.
        usort($windows, fn ($a, $b) => $a[0] <=> $b[0]);
        $merged = [];
        foreach ($windows as [$from, $to]) {
            $last = array_key_last($merged);
            if ($last !== null && $from->lt($merged[$last][1])) {
                $merged[$last][1] = $merged[$last][1]->max($to);
            } else {
                $merged[] = [$from, $to];
            }
        }

        $step = $session + $break;
        foreach ($merged as [$from, $to]) {
            // Keep the original cadence across midnight. Group each slot by its start date.
            if ($from->lt($date)) {
                $from = $from->addMinutes((int) ceil($from->diffInMinutes($date) / $step) * $step);
            }
            for ($s = $from; $s->lt($dayEnd) && $s->addMinutes($session)->lte($to); $s = $s->addMinutes($step)) {
                $e = $s->addMinutes($session);
                if ($s->lt($earliest) || $s->gte($latest) || $this->overlaps($closed, $s, $e) || $this->overlaps($busy, $s, $e)) {
                    continue;
                }
                $slots[$s->getTimestamp()] = $s;
            }
        }
        ksort($slots);

        return array_values($slots);
    }

    /** @param list<array{0: CarbonImmutable, 1: CarbonImmutable}> $ranges */
    private function overlaps(array $ranges, CarbonImmutable $start, CarbonImmutable $end): bool
    {
        foreach ($ranges as [$a, $b]) {
            if ($start->lt($b) && $end->gt($a)) {
                return true;
            }
        }

        return false;
    }
}
