<div>
    <x-ui.page-header title="تنظیمات" description="قواعد قابل‌تنظیم سامانه. هر تغییر با نام شما در گزارش رخدادها ثبت می‌شود."/>

    @if ($notice)
        <x-ui.alert tone="success" class="mb-6">{{ $notice }}</x-ui.alert>
    @endif
    @if ($errors->any())
        <x-ui.alert tone="danger" class="mb-6">برخی مقادیر معتبر نیستند. موارد مشخص‌شده را اصلاح کنید.</x-ui.alert>
    @endif

    <form wire:submit="save" class="space-y-6">
        @foreach ($groups as $group => $definitions)
            <x-ui.card :title="$groupLabels[$group] ?? $group">
                <div class="grid gap-5 md:grid-cols-2">
                    @foreach ($definitions as $key => $definition)
                        @php $field = 'values.'.$definition['field']; $id = 'set-'.$definition['field']; @endphp
                        <div class="space-y-1.5">
                            @if ($definition['type'] === 'bool')
                                <label class="flex items-center gap-2.5 text-sm font-semibold text-stone-700">
                                    <input type="checkbox" wire:model="{{ $field }}" class="size-4 rounded border-stone-300 text-brand-700 focus:ring-brand-500">
                                    {{ $definition['label'] }}
                                </label>
                            @else
                                <label for="{{ $id }}" class="block text-sm font-semibold text-stone-700">{{ $definition['label'] }}</label>
                                @if ($definition['type'] === 'text')
                                    <textarea id="{{ $id }}" wire:model="{{ $field }}" rows="3" class="field @error($field) field-invalid @enderror"></textarea>
                                @else
                                    <input id="{{ $id }}" wire:model="{{ $field }}"
                                        type="{{ $definition['type'] === 'int' ? 'number' : 'text' }}"
                                        @if ($definition['type'] === 'int') dir="ltr" min="{{ $definition['min'] ?? '' }}" max="{{ $definition['max'] ?? '' }}" @endif
                                        class="field @error($field) field-invalid @enderror">
                                @endif
                                @error($field)
                                    <p class="text-sm text-red-600">{{ $message }}</p>
                                @else
                                    @if ($definition['type'] === 'int')
                                        <p class="text-xs text-stone-500">پیش‌فرض: {{ fa_num($definition['default']) }} · بازه مجاز: {{ fa_num($definition['min'] ?? 0) }} تا {{ fa_num($definition['max'] ?? 0) }}</p>
                                    @endif
                                @enderror
                            @endif
                        </div>
                    @endforeach
                </div>
            </x-ui.card>
        @endforeach

        <div class="flex justify-end">
            <x-ui.button type="submit" target="save" icon="check">ذخیره تنظیمات</x-ui.button>
        </div>
    </form>
</div>
