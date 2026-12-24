<div>
    <x-ui.page-header title="بررسی عکس‌ها" description="عکس‌ها تا پیش از تأیید به هیچ عضوی نمایش داده نمی‌شوند. چهره باید واضح و عکس متعلق به خود عضو باشد."/>

    @if ($notice)
        <x-ui.alert :tone="$noticeTone" class="mb-6">{{ $notice }}</x-ui.alert>
    @endif

    <div class="mb-5 flex gap-2" role="tablist">
        @foreach (['pending' => 'در انتظار بررسی ('.fa_num($pendingCount).')', 'reviewed' => 'بررسی‌شده‌ها'] as $key => $label)
            <button type="button" role="tab" wire:click="$set('tab', '{{ $key }}')" aria-selected="{{ $tab === $key ? 'true' : 'false' }}" @class([
                'rounded-xl px-4 py-2 text-sm font-semibold transition',
                'bg-brand-700 text-white' => $tab === $key,
                'bg-white text-stone-600 ring-1 ring-stone-200 hover:text-stone-900' => $tab !== $key,
            ])>{{ $label }}</button>
        @endforeach
    </div>

    @if ($photos->isEmpty())
        <x-ui.card><x-ui.empty icon="camera" :title="$tab === 'pending' ? 'عکسی در انتظار بررسی نیست' : 'هنوز عکسی بررسی نشده است'"/></x-ui.card>
    @else
        <div class="grid gap-5 sm:grid-cols-2 xl:grid-cols-4" wire:loading.class="opacity-60">
            @foreach ($photos as $photo)
                <div class="card overflow-hidden" wire:key="photo-{{ $photo->uuid }}">
                    <div class="aspect-square bg-stone-100">
                        @if ($photo->path)
                            <a href="{{ $photo->url() }}" target="_blank" rel="noopener" title="نمایش اندازه کامل">
                                <img src="{{ $photo->url('thumb') }}" alt="عکس {{ $photo->user->fullName() }}" class="size-full object-cover" loading="lazy">
                            </a>
                        @else
                            <div class="grid size-full place-items-center text-sm text-stone-400">فایل حذف شده است</div>
                        @endif
                    </div>
                    <div class="space-y-3 p-4">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                @can('members.view')
                                    <a href="{{ route('admin.users.show', $photo->user) }}" class="block truncate font-bold text-stone-900 hover:text-brand-700">{{ $photo->user->fullName() }}</a>
                                @else
                                    <p class="truncate font-bold text-stone-900">{{ $photo->user->fullName() }}</p>
                                @endcan
                                <p class="text-xs text-stone-500">{{ \App\Support\Iran\Jalali::ago($photo->created_at) }} · {{ fa_num((string) $photo->width) }}×{{ fa_num((string) $photo->height) }}</p>
                            </div>
                            <x-ui.badge :tone="$photo->status->tone()">{{ $photo->status->label() }}</x-ui.badge>
                        </div>

                        @if ($photo->status->value === 'pending')
                            <div class="grid grid-cols-2 gap-2">
                                <x-ui.button size="sm" icon="check" wire:click="approve('{{ $photo->uuid }}')" target="approve">تأیید</x-ui.button>
                                <x-ui.button size="sm" variant="secondary" icon="x" class="text-red-700" wire:click="openReject('{{ $photo->uuid }}')">رد</x-ui.button>
                            </div>
                        @else
                            <p class="text-xs leading-6 text-stone-500">
                                {{ $photo->reviewer?->fullName() ?? '—' }} · {{ fa_date($photo->reviewed_at) }}
                                @if ($photo->rejection_reason)<span class="block text-red-700">{{ $photo->rejection_reason }}</span>@endif
                            </p>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
        <div class="mt-6">{{ $photos->links() }}</div>
    @endif

    <x-ui.modal model="showReject" title="رد عکس">
        <form id="reject-form" wire:submit="reject" class="space-y-3">
            <p class="text-sm text-stone-600">دلیل رد به عضو نمایش داده می‌شود و فایل عکس حذف می‌شود.</p>
            <div class="flex flex-wrap gap-2">
                @foreach ($reasons as $preset)
                    <button type="button" wire:click="$set('reason', @js($preset))" class="rounded-lg border border-stone-200 px-2.5 py-1 text-xs text-stone-700 hover:border-brand-400 hover:bg-brand-50">{{ $preset }}</button>
                @endforeach
            </div>
            <label for="reject-reason" class="block text-sm font-semibold text-stone-700">دلیل</label>
            <textarea id="reject-reason" wire:model="reason" rows="3" maxlength="300" class="field @error('reason') field-invalid @enderror"></textarea>
            @error('reason')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
        </form>
        <x-slot:footer>
            <x-ui.button variant="secondary" size="sm" x-on:click="open = false">انصراف</x-ui.button>
            <x-ui.button type="submit" form="reject-form" variant="danger" size="sm" target="reject">رد عکس</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>
</div>
