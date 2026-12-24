{{--
  Required / optional documents with their uploads.
  $rows: [['type' => CounselingDocumentType, 'documents' => Collection]], $editable: center may upload/remove,
  $reviewable: admin review buttons (wire:click="reviewDocument(id, 'accepted'|'rejected')").
--}}
@php $maxMb = fa_num((int) round(setting('counseling.max_document_kb') / 1024)); @endphp
<div class="space-y-4">
    @error('documents')<x-ui.alert tone="danger">{{ $message }}</x-ui.alert>@enderror
    @forelse ($rows as $index => ['type' => $type, 'documents' => $documents])
        <div class="rounded-xl border border-stone-200 p-4" wire:key="doc-type-{{ $type->id }}">
            <div class="flex flex-wrap items-start justify-between gap-2">
                <div class="min-w-0">
                    <p class="font-semibold text-stone-900">{{ $type->title }}
                        @if ($type->is_required)<span class="text-sm font-normal text-red-600">(الزامی)</span>@else<span class="text-sm font-normal text-stone-500">(اختیاری)</span>@endif
                    </p>
                    @if ($type->description)<p class="mt-1 text-sm leading-7 text-stone-500">{{ $type->description }}</p>@endif
                </div>
                @if ($documents->isEmpty())<x-ui.badge tone="{{ $type->is_required ? 'warning' : 'neutral' }}">بارگذاری نشده</x-ui.badge>@endif
            </div>

            @foreach ($documents as $doc)
                <div class="mt-3 flex flex-wrap items-center justify-between gap-3 rounded-lg bg-stone-50 px-3 py-2.5 text-sm" wire:key="doc-{{ $doc->id }}">
                    <div class="flex min-w-0 items-center gap-2">
                        <x-ui.icon name="document" class="size-5 shrink-0 text-stone-400"/>
                        <a href="{{ route('counseling.document', $doc) }}" target="_blank" rel="noopener" class="truncate font-semibold text-brand-700 hover:underline" dir="auto">{{ $doc->original_name }}</a>
                        <span class="shrink-0 text-xs text-stone-500">{{ $doc->sizeLabel() }} · {{ fa_date($doc->created_at) }}</span>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <x-ui.badge :tone="$doc->status->tone()">{{ $doc->status->label() }}</x-ui.badge>
                        @if ($reviewable ?? false)
                            @if ($doc->status->value !== 'accepted')
                                <button type="button" wire:click="reviewDocument({{ $doc->id }}, 'accepted')" class="font-semibold text-emerald-700 hover:underline">پذیرش</button>
                            @endif
                            @if ($doc->status->value !== 'rejected')
                                <button type="button" wire:click="startRejectDocument({{ $doc->id }})" class="font-semibold text-red-700 hover:underline">رد</button>
                            @endif
                        @endif
                        @if (($editable ?? false) && $doc->status->value !== 'accepted')
                            <button type="button" wire:click="deleteDocument({{ $doc->id }})" wire:confirm="این فایل حذف شود؟" class="font-semibold text-red-700 hover:underline">حذف</button>
                        @endif
                    </div>
                    @if ($doc->review_note)
                        <p class="w-full text-xs leading-6 {{ $doc->status->value === 'rejected' ? 'text-red-700' : 'text-stone-500' }}">نظر بررسی‌کننده: {{ $doc->review_note }}</p>
                    @endif
                </div>
            @endforeach

            @if ($editable ?? false)
                <div class="mt-3" wire:key="upload-row-{{ $type->id }}"
                    x-data="{
                        progress: 0, busy: false, saved: false, failure: '',
                        send(input) {
                            const file = input.files[0];
                            if (!file || this.busy) return;
                            input.value = '';
                            this.saved = false;
                            this.failure = '';
                            if (!file.size || file.size > {{ (int) setting('counseling.max_document_kb') * 1024 }}) {
                                this.failure = !file.size ? 'فایل انتخاب‌شده خالی است.' : 'حجم فایل بیشتر از حد مجاز است. حداکثر {{ $maxMb }} مگابایت.';
                                return;
                            }
                            const request = new XMLHttpRequest();
                            const data = new FormData();
                            data.append('document', file);
                            data.append('_token', this.$refs.token.value);
                            this.busy = true;
                            this.progress = 0;
                            request.open('POST', input.dataset.url);
                            request.setRequestHeader('Accept', 'application/json');
                            request.responseType = 'json';
                            request.timeout = 120000;
                            request.upload.onprogress = e => {
                                if (e.lengthComputable) this.progress = Math.floor(100 * e.loaded / e.total);
                            };
                            request.onloadend = () => {
                                this.busy = false;
                                if (request.status === 201 && request.response?.saved) {
                                    this.saved = true;
                                    this.$wire.$refresh();
                                    return;
                                }
                                const messages = {
                                    0: 'پاسخ سرور دریافت نشد. صفحه را تازه کنید و وضعیت مدرک را بررسی کنید.',
                                    401: 'لطفاً دوباره وارد حساب شوید.',
                                    419: 'نشست به پایان رسیده است. صفحه را تازه کنید.',
                                    413: 'حجم فایل بیشتر از حد مجاز است.',
                                    422: request.response?.message,
                                    429: 'لطفاً یک دقیقه دیگر دوباره تلاش کنید.'
                                };
                                this.failure = messages[request.status] || 'ذخیره مدرک انجام نشد. دوباره تلاش کنید.';
                            };
                            request.send(data);
                        }
                    }">
                    <input type="hidden" x-ref="token" value="{{ csrf_token() }}">
                    <label for="upload-{{ $type->id }}" class="sr-only">بارگذاری {{ $type->title }}</label>
                    <input id="upload-{{ $type->id }}" type="file" data-url="{{ $rows[$index]['uploadUrl'] }}" x-on:change="send($el)" x-bind:disabled="busy" accept="application/pdf,image/jpeg,image/png,image/webp"
                        class="block w-full text-sm text-stone-600 file:me-3 file:rounded-lg file:border-0 file:bg-brand-50 file:px-4 file:py-2 file:font-semibold file:text-brand-800 hover:file:bg-brand-100">
                    <div x-show="busy" x-cloak class="mt-2 h-2 overflow-hidden rounded-full bg-stone-100" role="progressbar" :aria-valuenow="progress" aria-valuemin="0" aria-valuemax="100" aria-label="پیشرفت بارگذاری">
                        <div class="h-full rounded-full bg-brand-600 transition-all" :style="`width: ${progress}%`"></div>
                    </div>
                    <p x-cloak x-show="busy" role="status" class="mt-1 text-xs text-stone-500">در حال بررسی و ذخیره فایل…</p>
                    <p x-cloak x-show="saved" role="status" class="mt-2 text-sm font-semibold text-emerald-700">مدرک با موفقیت ذخیره شد و در انتظار بررسی است.</p>
                    <p x-cloak x-show="failure" x-text="failure" role="alert" class="mt-2 text-sm text-red-600"></p>
                    <p class="mt-1 text-xs text-stone-500">پس از انتخاب، فایل خودکار ذخیره می‌شود. PDF یا تصویر، حداکثر {{ $maxMb }} مگابایت.{{ $documents->isNotEmpty() ? ' فایل تازه جایگزین نسخه‌های تأییدنشده می‌شود.' : '' }}</p>
                </div>
            @endif
        </div>
    @empty
        <p class="text-sm text-stone-500">مدرکی تعریف نشده است.</p>
    @endforelse
</div>
