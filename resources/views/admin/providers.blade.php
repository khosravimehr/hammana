<div>
    <x-ui.page-header title="سرویس‌دهنده‌ها" description="اطلاعات اتصال به سرویس پیامک، احراز هویت و درگاه پرداخت. کلیدها رمزنگاری‌شده نگه داشته می‌شوند و پس از ذخیره دیگر نمایش داده نمی‌شوند؛ مقدار خالی یعنی «بدون تغییر»."/>
    @if ($notice)<x-ui.alert tone="success" class="mb-6">{{ $notice }}</x-ui.alert>@endif
    @production
    @else
        <x-ui.alert tone="info" class="mb-6">محیط فعلی «{{ app()->environment() }}» است؛ گزینه‌های آزمایشی فقط بیرون از محیط اصلی (production) نمایش داده می‌شوند.</x-ui.alert>
    @endproduction

    <div class="grid gap-6 xl:grid-cols-3">
        @foreach ($groups as $group => $def)
            <x-ui.card :title="$def['label']" :description="$def['description']" wire:key="group-{{ $group }}">
                <form wire:submit="save('{{ $group }}')" class="space-y-4" novalidate>
                    @foreach ($def['rows'] as $row)
                        <div class="space-y-1.5" wire:key="f-{{ $row['slot'] }}">
                            <div class="flex items-center justify-between gap-2">
                                <label for="p-{{ $row['slot'] }}" class="text-sm font-semibold text-stone-700">{{ $row['label'] }}</label>
                                @if ($row['overridden'])
                                    <span class="flex items-center gap-2">
                                        <x-ui.badge tone="brand">ذخیره در پنل</x-ui.badge>
                                        <button type="button" wire:click="clear('{{ $row['key'] }}')" wire:confirm="مقدار ذخیره‌شده حذف شود و مقدار .env به کار رود؟" class="text-xs font-semibold text-red-700 hover:underline">حذف</button>
                                    </span>
                                @endif
                            </div>
                            @if ($row['type'] === 'driver')
                                <select id="p-{{ $row['slot'] }}" wire:model="values.{{ $row['slot'] }}" class="field">
                                    @foreach ($row['options'] as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                                </select>
                                @error('values.'.$row['slot'])<p class="text-sm text-red-600">{{ $message }}</p>@enderror
                            @elseif ($row['type'] === 'secret')
                                <input id="p-{{ $row['slot'] }}" type="password" wire:model="secrets.{{ $row['slot'] }}" dir="ltr" autocomplete="new-password"
                                    placeholder="{{ $row['configured'] ? 'تنظیم شده؛ برای تغییر، مقدار تازه را وارد کنید' : 'تنظیم نشده' }}" class="field @error('secrets.'.$row['slot']) field-invalid @enderror">
                                @error('secrets.'.$row['slot'])<p class="text-sm text-red-600">{{ $message }}</p>@enderror
                            @else
                                <input id="p-{{ $row['slot'] }}" type="text" wire:model="values.{{ $row['slot'] }}" dir="ltr" class="field @error('values.'.$row['slot']) field-invalid @enderror">
                                @error('values.'.$row['slot'])<p class="text-sm text-red-600">{{ $message }}</p>@enderror
                            @endif
                        </div>
                    @endforeach
                    <x-ui.button type="submit" size="sm" target="save">ذخیره</x-ui.button>
                </form>
            </x-ui.card>
        @endforeach
    </div>
</div>
