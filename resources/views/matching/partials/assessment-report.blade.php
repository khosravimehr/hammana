{{-- Detailed (multi-dimensional) compatibility: bands and template sentences only, never raw answers. --}}
<x-ui.card title="هم‌خوانی تفصیلی" description="بر پایهٔ بخش‌های ارزیابی که هر دو پاسخ داده‌اید.">
    <x-slot:actions><x-ui.badge :tone="$report['tone']" class="text-sm">{{ $report['band_label'] }}</x-ui.badge></x-slot:actions>

    @if ($report['deal_breaker_note'])
        <x-ui.alert tone="warning" class="mb-4">{{ $report['deal_breaker_note'] }}</x-ui.alert>
    @endif

    @if ($report['status'] === 'insufficient')
        <p class="mb-4 text-sm leading-7 text-stone-600">
            هنوز بخش‌های مشترک کافی پاسخ داده نشده است، پس نتیجهٔ کلی اعلام نمی‌شود. هر بخشی که هر دو کامل کرده‌اید جداگانه نشان داده شده است.
            <a href="{{ route('questionnaires.index') }}" class="font-semibold text-brand-700 underline">ادامهٔ ارزیابی</a>
        </p>
    @else
        <p class="mb-4 text-xs text-stone-500">میزان اطمینان به این نتیجه: <span class="font-semibold text-stone-700">{{ $report['confidence'] }}</span></p>
    @endif

    @php $validDomains = collect($report['domains'])->where('status', 'valid'); @endphp
    @if ($validDomains->isNotEmpty())
        <div class="mb-5 grid gap-2 sm:grid-cols-2">
            @foreach ($report['domains'] as $d)
                <div class="flex items-center justify-between gap-2 rounded-xl border border-stone-100 px-3 py-2 text-sm">
                    <span class="{{ $d['status'] === 'valid' ? 'text-stone-800' : 'text-stone-400' }}">{{ $d['title'] }}</span>
                    @if ($d['status'] === 'valid')<x-ui.badge :tone="$d['tone']">{{ $d['band_label'] }}</x-ui.badge>
                    @else<span class="text-xs text-stone-400">اطلاعات کافی نیست</span>@endif
                </div>
            @endforeach
        </div>
    @endif

    @foreach ([
        'strengths' => ['دیدگاه‌های نزدیک', 'check-circle', 'text-emerald-600'],
        'complements' => ['تفاوت‌هایی که مکمل یکدیگرند', 'sparkles', 'text-brand-600'],
        'discuss' => ['موضوعاتی که پیش از تصمیم باید گفت‌وگو شود', 'warning', 'text-red-600'],
        'compromise' => ['تفاوت‌هایی که با گفت‌وگو و انعطاف قابل‌حل است', 'info', 'text-gold-600'],
        'missing_topics' => ['اطلاعاتی که هنوز کم است', 'document', 'text-stone-400'],
    ] as $key => [$heading, $icon, $color])
        @if ($report[$key] !== [])
            <h4 class="mb-2 mt-4 text-sm font-bold text-stone-700 first:mt-0">{{ $heading }}</h4>
            <ul class="space-y-2">
                @foreach ($report[$key] as $line)
                    <li class="flex items-start gap-2.5 text-sm leading-7 text-stone-700"><x-ui.icon :name="$icon" class="mt-1 size-5 shrink-0 {{ $color }}"/>{{ $line }}</li>
                @endforeach
            </ul>
        @endif
    @endforeach

    <p class="mt-4 border-t border-stone-100 pt-3 text-xs leading-6 text-stone-500">این نتیجه فقط از پاسخ‌های هر دو نفر به‌دست آمده و پاسخ‌های خصوصی هیچ‌کدام را نشان نمی‌دهد. راهنمای گفت‌وگوست؛ تشخیص، پیش‌بینی یا تضمین موفقیت ازدواج نیست.</p>
</x-ui.card>
