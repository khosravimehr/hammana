<div>
    <x-ui.page-header title="قوانین و حریم خصوصی" description="هر تغییر یک نسخه تازه است. نسخه‌های منتشرشده قابل ویرایش نیستند، تا پذیرش هر کاربر همیشه به متن دقیقی که دیده اشاره کند."/>

    <div class="mb-6 flex flex-wrap gap-2" role="tablist">
        @foreach ($types as $key => $label)
            <button type="button" role="tab" aria-selected="{{ $type === $key ? 'true' : 'false' }}" wire:click="$set('type', '{{ $key }}')"
                @class(['rounded-full px-4 py-2 text-sm font-semibold', 'bg-brand-700 text-white' => $type === $key, 'bg-white text-stone-700 ring-1 ring-stone-200 hover:bg-stone-50' => $type !== $key])>{{ $label }}</button>
        @endforeach
    </div>

    @if ($notice)<x-ui.alert :tone="$noticeTone" class="mb-6">{{ $notice }}</x-ui.alert>@endif

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="xl:col-span-2">
            @if ($draftId)
                <x-ui.card title="پیش‌نویس نسخه تازه" description="متن با Markdown نوشته می‌شود (# عنوان، **پررنگ**، - فهرست). HTML پذیرفته نمی‌شود.">
                    <form wire:submit="saveDraft" class="space-y-4" novalidate>
                        <x-ui.input name="title" label="عنوان" maxlength="200"/>
                        <div class="space-y-1.5">
                            <label for="legal-body" class="block text-sm font-semibold text-stone-700">متن</label>
                            <textarea id="legal-body" wire:model="body" rows="18" class="field font-mono text-sm leading-7 @error('body') field-invalid @enderror"></textarea>
                            @error('body')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
                        </div>
                        <label class="flex items-start gap-2.5 text-sm text-stone-700">
                            <input type="checkbox" wire:model.live="requires_reconsent" class="mt-1 size-4 rounded border-stone-300 text-brand-700">
                            <span>تغییر مهم است: اعضای فعلی باید پیش از ادامه، این نسخه را دوباره بپذیرند.</span>
                        </label>
                        <x-ui.textarea name="change_summary" :label="$requires_reconsent ? 'خلاصه تغییرات (به اعضا نمایش داده می‌شود)' : 'خلاصه تغییرات (اختیاری)'" rows="3" maxlength="500"/>
                        <div class="flex flex-wrap gap-2">
                            <x-ui.button type="submit" variant="secondary" target="saveDraft">ذخیره پیش‌نویس</x-ui.button>
                            <x-ui.button type="button" variant="ghost" wire:click="$toggle('preview')">{{ $preview ? 'بستن پیش‌نمایش' : 'پیش‌نمایش' }}</x-ui.button>
                            <x-ui.button type="button" wire:click="publish" wire:confirm="این نسخه منتشر شود؟ پس از انتشار قابل ویرایش نیست." target="publish">انتشار</x-ui.button>
                            <x-ui.button type="button" variant="ghost" wire:click="discard" wire:confirm="پیش‌نویس حذف شود؟" class="text-red-700">حذف پیش‌نویس</x-ui.button>
                        </div>
                    </form>
                    @if ($previewHtml)
                        <div class="prose-legal mt-6 rounded-xl border border-stone-200 p-6">{!! $previewHtml !!}</div>
                    @endif
                </x-ui.card>
            @else
                <x-ui.card title="نسخه فعلی" :description="$current ? 'نسخه '.fa_num($current->version).' · منتشرشده در '.fa_date($current->published_at, 'j F Y') : 'هنوز نسخه‌ای منتشر نشده است.'">
                    <x-slot:actions>
                        <x-ui.button size="sm" icon="pencil" wire:click="startDraft" target="startDraft">نسخه تازه</x-ui.button>
                    </x-slot:actions>
                    @if ($viewing ?? $current)
                        <div class="prose-legal">{!! ($viewing ?? $current)->html() !!}</div>
                    @endif
                </x-ui.card>
            @endif
        </div>

        <x-ui.card title="نسخه‌های منتشرشده" padding="p-0">
            <ul class="divide-y divide-stone-100">
                @forelse ($versions as $v)
                    <li class="flex items-center justify-between gap-3 px-5 py-3 text-sm" wire:key="v-{{ $v->id }}">
                        <div>
                            <p class="font-semibold text-stone-800">نسخه {{ fa_num($v->version) }}
                                @if ($current?->id === $v->id)<x-ui.badge tone="success">فعلی</x-ui.badge>@endif
                                @if ($v->requires_reconsent)<x-ui.badge tone="warning">پذیرش دوباره</x-ui.badge>@endif
                            </p>
                            <p class="text-xs text-stone-500">{{ fa_date($v->published_at, 'j F Y') }} · {{ fa_num($acceptances[$v->id] ?? 0) }} پذیرش</p>
                        </div>
                        @unless ($draftId)
                            <button type="button" wire:click="view({{ $v->id }})" class="text-sm font-semibold text-brand-700 hover:underline">نمایش</button>
                        @endunless
                    </li>
                @empty
                    <li class="px-5 py-4 text-sm text-stone-500">نسخه‌ای منتشر نشده است.</li>
                @endforelse
            </ul>
        </x-ui.card>
    </div>
</div>
