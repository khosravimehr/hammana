{{-- Status history. $events: CounselingStatusEvent collection; $internal: show admin-only notes. --}}
@php $labels = collect(\App\Modules\Counseling\Enums\ApprovalStatus::cases())->mapWithKeys(fn ($s) => [$s->value => $s->label()])->all()
    + collect(\App\Modules\Counseling\Enums\AppointmentStatus::cases())->mapWithKeys(fn ($s) => [$s->value => $s->label()])->all(); @endphp
<ol class="space-y-3">
    @forelse ($events as $event)
        <li class="border-s-2 border-stone-200 ps-4 text-sm" wire:key="ev-{{ $event->id }}">
            <p class="font-semibold text-stone-800">
                {{ $event->from_status ? ($labels[$event->from_status] ?? $event->from_status).' ← ' : '' }}{{ $labels[$event->to_status] ?? $event->to_status }}
            </p>
            <p class="text-xs text-stone-500">{{ fa_date($event->created_at, 'j F Y، H:i') }}@if ($internal ?? false) · {{ $event->actor?->fullName() ?? 'سامانه' }}@endif</p>
            @if ($event->message)<p class="mt-1 leading-7 text-stone-700">{{ branded_text($event->message) }}</p>@endif
            @if (($internal ?? false) && $event->internal_note)<p class="mt-1 rounded-lg bg-gold-50 px-2 py-1 leading-7 text-gold-900">یادداشت داخلی: {{ $event->internal_note }}</p>@endif
        </li>
    @empty
        <li class="text-sm text-stone-500">هنوز رویدادی ثبت نشده است.</li>
    @endforelse
</ol>
