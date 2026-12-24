<div>
    <x-ui.page-header title="قالب‌های پیامک" description="متن پیامک‌های اطلاع‌رسانی را ویرایش کنید. کدهای تأیید (OTP) از قالب ثبت‌شده نزد سرویس پیامک ارسال می‌شوند و اینجا قابل ویرایش نیستند. متن دعوت دوستان در «تنظیمات» است."/>
    @if ($notice)<x-ui.alert tone="success" class="mb-6">{{ $notice }}</x-ui.alert>@endif
    <div class="grid gap-5 xl:grid-cols-2">
        @foreach ($templates as $t)
            <x-ui.card :title="$t['label']" wire:key="tpl-{{ $t['key'] }}">
                <x-slot:actions>@if ($t['overridden'])<x-ui.badge tone="brand">ویرایش‌شده</x-ui.badge>@endif</x-slot:actions>
                <textarea wire:model="texts.{{ $t['key'] }}" rows="3" maxlength="300" class="field leading-7 @error('texts.'.$t['key']) field-invalid @enderror" aria-label="{{ $t['label'] }}"></textarea>
                @error('texts.'.$t['key'])<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                <div class="mt-3 flex flex-wrap items-center justify-between gap-2">
                    <p class="text-xs text-stone-500">@if ($t['placeholders'])جای‌نگهدارها: <span dir="ltr" class="font-mono">{{ implode(' ', $t['placeholders']) }}</span>@else بدون جای‌نگهدار @endif</p>
                    <div class="flex gap-2">
                        @if ($t['overridden'])<x-ui.button size="sm" variant="ghost" wire:click="restore('{{ $t['key'] }}')">بازگردانی پیش‌فرض</x-ui.button>@endif
                        <x-ui.button size="sm" wire:click="save('{{ $t['key'] }}')" target="save">ذخیره</x-ui.button>
                    </div>
                </div>
            </x-ui.card>
        @endforeach
    </div>
</div>
