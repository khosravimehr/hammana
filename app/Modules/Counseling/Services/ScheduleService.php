<?php

namespace App\Modules\Counseling\Services;

use App\Models\User;
use App\Modules\Counseling\Enums\ConsultationMethod;
use App\Modules\Counseling\Models\CounselingAppointment;
use App\Modules\Counseling\Models\CounselingCenter;
use App\Modules\Counseling\Models\Counselor;
use App\Modules\Counseling\Models\CounselorAvailability;
use App\Modules\Counseling\Models\CounselorMethod;
use App\Modules\Counseling\Models\CounselorScheduleException;
use App\Modules\Counseling\Support\CounselingCatalog;
use App\Support\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Consultation methods, weekly working hours and dated exceptions of counselors. Any user of
 * the counselor's own center (including reception staff) or an admin may change them.
 * Changing a schedule never touches existing appointments.
 */
class ScheduleService
{
    public function __construct(private readonly CenterAccess $access, private readonly AuditLogger $audit) {}

    /** @throws ValidationException */
    public function saveMethod(Counselor $counselor, ConsultationMethod $method, array $data, User $actor): CounselorMethod
    {
        $this->authorize($counselor->counseling_center_id, $actor);
        $enabled = (bool) ($data['is_enabled'] ?? false);
        $online = $method === ConsultationMethod::Online;
        $data = Validator::make($data, [
            'is_enabled' => ['boolean'],
            'session_minutes' => ['required', 'integer', 'min:15', 'max:180'],
            'buffer_minutes' => ['required', 'integer', 'min:0', 'max:60'],
            'location_mode' => [$online ? 'nullable' : 'required', Rule::in(['center', 'custom'])],
            'location_address' => [! $online && ($data['location_mode'] ?? '') === 'custom' ? 'required' : 'nullable', 'string', 'max:300'],
            'online_provider' => [$online && $enabled ? 'required' : 'nullable', Rule::in(array_keys(CounselingCatalog::ONLINE_PROVIDERS))],
            'meeting_link' => [$online && $enabled ? 'required' : 'nullable', 'url:https', 'max:500'],
            'fee_toman' => ['nullable', 'integer', 'min:0', 'max:100000000'],
        ], [], [
            'session_minutes' => 'مدت جلسه', 'buffer_minutes' => 'فاصله بین جلسه‌ها', 'location_mode' => 'محل جلسه',
            'location_address' => 'نشانی محل جلسه', 'online_provider' => 'روش برگزاری آنلاین', 'meeting_link' => 'پیوند جلسه', 'fee_toman' => 'هزینه جلسه',
        ])->validate();

        return DB::transaction(function () use ($counselor, $method, $data, $enabled, $online, $actor) {
            Counselor::lockForUpdate()->findOrFail($counselor->id);
            $row = $counselor->methods()->firstOrNew(['method' => $method]);
            $row->fill([
                'is_enabled' => $enabled,
                'session_minutes' => (int) $data['session_minutes'],
                'buffer_minutes' => (int) $data['buffer_minutes'],
                'location_mode' => $online ? 'center' : $data['location_mode'],
                'location_address' => $online ? null : ($data['location_address'] ?? null),
                'online_provider' => $online ? ($data['online_provider'] ?? null) : null,
                'meeting_link' => $online ? ($data['meeting_link'] ?? null) : null,
                'fee_rial' => isset($data['fee_toman']) && $data['fee_toman'] !== '' ? (int) $data['fee_toman'] * 10 : null,
            ])->save();
            $this->audit->log('counseling.method_saved', $counselor, ['method' => $method->value, 'enabled' => $enabled], $actor);

            return $row;
        });
    }

    /** @throws ValidationException */
    public function addAvailability(Counselor $counselor, array $data, User $actor): CounselorAvailability
    {
        $this->authorize($counselor->counseling_center_id, $actor);
        $data = Validator::make($data, [
            'weekday' => ['required', 'integer', 'between:0,6'],
            'starts_at' => ['required', 'date_format:H:i'],
            'ends_at' => ['required', 'date_format:H:i', 'after:starts_at'],
            'methods' => ['required', 'array', 'min:1'],
            'methods.*' => [Rule::in(array_map(fn ($m) => $m->value, ConsultationMethod::cases()))],
            'effective_from' => ['nullable', 'date'],
            'effective_until' => ['nullable', 'date', 'after_or_equal:effective_from'],
        ], ['ends_at.after' => 'پایان بازه باید بعد از شروع آن باشد.', 'methods.required' => 'دست‌کم یک روش مشاوره را برای این بازه انتخاب کنید.'],
            ['weekday' => 'روز هفته', 'starts_at' => 'ساعت شروع', 'ends_at' => 'ساعت پایان', 'effective_from' => 'تاریخ شروع اعتبار', 'effective_until' => 'تاریخ پایان اعتبار'])->validate();

        return DB::transaction(function () use ($counselor, $data, $actor) {
            Counselor::whereKey($counselor->id)->lockForUpdate()->first();
            $overlap = CounselorAvailability::where(['counselor_id' => $counselor->id, 'weekday' => $data['weekday']])
                ->where('starts_at', '<', $data['ends_at'].':00')->where('ends_at', '>', $data['starts_at'].':00')
                // Date ranges overlap unless one ends before the other starts (null = open-ended).
                ->when($data['effective_from'] ?? null, fn ($q, $from) => $q->where(fn ($q) => $q->whereNull('effective_until')->orWhere('effective_until', '>=', $from)))
                ->when($data['effective_until'] ?? null, fn ($q, $until) => $q->where(fn ($q) => $q->whereNull('effective_from')->orWhere('effective_from', '<=', $until)))
                ->exists();
            if ($overlap) {
                throw ValidationException::withMessages(['starts_at' => 'این بازه با بازه دیگری در همین روز هم‌پوشانی دارد.']);
            }
            $row = $counselor->availabilities()->create([
                'weekday' => (int) $data['weekday'], 'starts_at' => $data['starts_at'].':00', 'ends_at' => $data['ends_at'].':00',
                'methods' => array_values(array_unique($data['methods'])),
                'effective_from' => $data['effective_from'] ?? null, 'effective_until' => $data['effective_until'] ?? null,
            ]);
            $this->audit->log('counseling.availability_added', $counselor, ['weekday' => $row->weekday], $actor);

            return $row;
        });
    }

    public function removeAvailability(Counselor $counselor, int $id, User $actor): void
    {
        $this->authorize($counselor->counseling_center_id, $actor);
        DB::transaction(function () use ($counselor, $id, $actor) {
            Counselor::lockForUpdate()->findOrFail($counselor->id);
            CounselorAvailability::where('counselor_id', $counselor->id)->findOrFail($id)->delete();
            $this->audit->log('counseling.availability_removed', $counselor, ['id' => $id], $actor);
        });
    }

    /**
     * A dated change: kind closed (holiday, leave, absence; counselor null = whole center)
     * or extra (additional working hours for one counselor).
     *
     * @throws ValidationException
     */
    public function addException(CounselingCenter $center, ?Counselor $counselor, array $data, User $actor): CounselorScheduleException
    {
        $this->authorize($center->id, $actor);
        if ($counselor && $counselor->counseling_center_id !== $center->id) {
            throw new AuthorizationException;
        }
        $data = Validator::make($data, [
            'kind' => ['required', Rule::in(['closed', 'extra'])],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after:starts_at'],
            'methods' => [($data['kind'] ?? '') === 'extra' ? 'required' : 'nullable', 'array'],
            'methods.*' => [Rule::in(array_map(fn ($m) => $m->value, ConsultationMethod::cases()))],
            'reason' => ['nullable', 'string', 'max:200'],
        ], ['ends_at.after' => 'پایان باید بعد از شروع باشد.', 'methods.required' => 'روش مشاوره ساعات اضافه را انتخاب کنید.'],
            ['starts_at' => 'شروع', 'ends_at' => 'پایان', 'reason' => 'توضیح'])->validate();
        if ($data['kind'] === 'extra' && $counselor === null) {
            throw ValidationException::withMessages(['kind' => 'ساعات اضافه فقط برای یک مشاور تعریف می‌شود.']);
        }
        if (CarbonImmutable::parse($data['ends_at'])->isPast()) {
            throw ValidationException::withMessages(['ends_at' => 'این بازه گذشته است.']);
        }

        return DB::transaction(function () use ($center, $counselor, $data, $actor) {
            CounselingCenter::lockForUpdate()->findOrFail($center->id);
            if ($data['kind'] === 'closed' && CounselingAppointment::where('counseling_center_id', $center->id)
                ->when($counselor, fn ($query) => $query->where('counselor_id', $counselor->id))
                ->whereIn('status', ['pending', 'confirmed'])
                ->where('starts_at', '<', $data['ends_at'])->where('ends_at', '>', $data['starts_at'])->exists()) {
                throw ValidationException::withMessages(['starts_at' => 'در این بازه نوبت فعال وجود دارد. ابتدا نوبت را جابه‌جا یا تعیین تکلیف کنید.']);
            }
            $row = new CounselorScheduleException([
                'counselor_id' => $counselor?->id, 'starts_at' => $data['starts_at'], 'ends_at' => $data['ends_at'],
                'kind' => $data['kind'], 'methods' => $data['kind'] === 'extra' ? array_values($data['methods']) : null, 'reason' => $data['reason'] ?? null,
            ]);
            $row->forceFill(['counseling_center_id' => $center->id, 'created_by' => $actor->id])->save();
            $this->audit->log('counseling.exception_added', $center, ['counselor' => $counselor?->id, 'kind' => $row->kind], $actor);

            return $row;
        });
    }

    public function removeException(CounselingCenter $center, int $id, User $actor): void
    {
        $this->authorize($center->id, $actor);
        DB::transaction(function () use ($center, $id, $actor) {
            CounselingCenter::lockForUpdate()->findOrFail($center->id);
            CounselorScheduleException::where('counseling_center_id', $center->id)->findOrFail($id)->delete();
            $this->audit->log('counseling.exception_removed', $center, ['id' => $id], $actor);
        });
    }

    private function authorize(int $centerId, User $actor): void
    {
        if (! $actor->can('counseling.manage') && ! $this->access->belongsTo($actor, $centerId)) {
            throw new AuthorizationException;
        }
    }
}
