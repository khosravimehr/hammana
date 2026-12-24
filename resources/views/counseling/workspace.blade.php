<div>
    <x-ui.page-header title="پرونده‌های مشاوره" :description="$center ? $center->name.' · '.$roleLabel : null"/>
    @if (! $center)
        <x-ui.card><x-ui.empty icon="lock" title="حساب مشاور شما فعال نیست" text="برای فعال‌سازی با مرکز مشاوره خود تماس بگیرید."/></x-ui.card>
    @else
        @if ($sessions->isNotEmpty())
            <h2 class="mb-3 font-bold text-stone-800">جلسه‌های پیش روی من</h2>
            <x-ui.card padding="p-0" class="mb-6">
                @foreach ($sessions as $s)
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-stone-100 px-5 py-3 last:border-0" wire:key="ss-{{ $s->id }}">
                        <p class="text-sm"><span class="font-semibold">{{ $s->when() }}</span> · {{ $s->method->label() }} · {{ $s->member->fullName() }}</p>
                        @if ($s->meeting_link)<a href="{{ $s->meeting_link }}" target="_blank" rel="noopener noreferrer" class="text-sm font-semibold text-brand-700 hover:underline">ورود به جلسه</a>@endif
                    </div>
                @endforeach
            </x-ui.card>
        @endif
        <x-ui.card padding="p-0">
            @forelse ($cases as $case)
                <a href="{{ route('counselor.case', $case) }}" class="flex flex-wrap items-center justify-between gap-3 border-b border-stone-100 px-5 py-4 last:border-0 hover:bg-stone-50" wire:key="cc-{{ $case->id }}">
                    <div>
                        <p class="font-bold text-stone-900">پرونده #{{ fa_num($case->id) }} · {{ $case->member->first_name }}</p>
                        <p class="text-sm text-stone-500">{{ $case->topic->label() }} · {{ fa_date($case->created_at) }}@if ($manager) · مشاور: {{ $case->counselor?->displayName() ?? 'تعیین نشده' }}@endif</p>
                    </div>
                    <x-ui.badge :tone="$case->status->tone()">{{ $case->status->label() }}</x-ui.badge>
                </a>
            @empty
                <x-ui.empty icon="document" title="پرونده‌ای برای شما نیست" text="فقط پرونده‌هایی که با رضایت عضو به شما یا مرکزتان سپرده شده‌اند نمایش داده می‌شوند."/>
            @endforelse
        </x-ui.card>
        @if ($cases->hasPages())<div class="mt-4">{{ $cases->links() }}</div>@endif
    @endif
</div>
