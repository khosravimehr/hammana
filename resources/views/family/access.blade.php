<div>
    <x-ui.page-header title="همراهی خانواده" description="اختیاری است. یکی از اعضای خانواده را دعوت کنید و خودتان انتخاب کنید چه چیزی را ببیند. پیام‌ها، اطلاعات هویتی و شماره تماس شما هرگز نمایش داده نمی‌شود."/>

    @if ($notice)
        <x-ui.alert tone="success" class="mb-6">{{ $notice }}</x-ui.alert>
    @endif

    <div class="grid gap-6 lg:grid-cols-3">
        <x-ui.card title="دعوت عضو خانواده">
            <form wire:submit="invite" class="space-y-4" novalidate>
                <x-ui.input name="name" label="نام"/>
                <x-ui.select name="relation" label="نسبت" :options="['mother' => 'مادر', 'father' => 'پدر', 'sibling' => 'خواهر یا برادر', 'other' => 'سایر بستگان']" :placeholder="null"/>
                <x-ui.input name="mobile" label="شماره موبایل" type="tel" ltr inputmode="tel"/>
                <fieldset class="space-y-2">
                    <legend class="text-sm font-semibold text-stone-700">چه چیزهایی را ببیند؟</legend>
                    @foreach ($sectionLabels as $key => $label)
                        <label class="flex items-start gap-2 text-sm"><input type="checkbox" wire:model="sections" value="{{ $key }}" class="mt-1 size-4 rounded border-stone-300 text-brand-700">{{ $label }}</label>
                    @endforeach
                    @error('sections')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
                </fieldset>
                <x-ui.button type="submit" block target="invite" icon="users">ارسال دعوت</x-ui.button>
                <p class="text-xs leading-6 text-stone-500">عضو خانواده فقط می‌بیند؛ نمی‌تواند به جای شما درخواست بفرستد یا بپذیرد.</p>
            </form>
        </x-ui.card>

        <div class="space-y-4 lg:col-span-2">
            @forelse ($participants as $p)
                <x-ui.card :title="$p->name.' ('.$p->relationLabel().')'" wire:key="fp-{{ $p->id }}">
                    <x-slot:actions>
                        <x-ui.badge :tone="$p->status === 'active' ? 'success' : ($p->status === 'revoked' ? 'neutral' : 'warning')">{{ $p->statusLabel() }}</x-ui.badge>
                    </x-slot:actions>
                    <p class="text-xs text-stone-500" dir="ltr" style="text-align:right">{{ fa_num($p->mobile_masked) }}</p>
                    @if ($p->status !== 'revoked')
                        <div class="mt-3 space-y-2">
                            @foreach ($sectionLabels as $key => $label)
                                <label class="flex items-start gap-2 text-sm"><input type="checkbox" wire:model="edit.{{ $p->id }}" value="{{ $key }}" class="mt-1 size-4 rounded border-stone-300 text-brand-700">{{ $label }}</label>
                            @endforeach
                        </div>
                        <div class="mt-4 flex flex-wrap gap-2">
                            <x-ui.button size="sm" variant="secondary" wire:click="savePermissions({{ $p->id }})" target="savePermissions">ذخیره دسترسی‌ها</x-ui.button>
                            <x-ui.button size="sm" variant="ghost" class="text-red-700" wire:click="revoke({{ $p->id }})" wire:confirm="دسترسی {{ $p->name }} لغو شود؟">لغو دسترسی</x-ui.button>
                        </div>
                    @endif
                    <details class="mt-4 border-t border-stone-100 pt-3 text-xs text-stone-600">
                        <summary class="cursor-pointer font-semibold">سابقه رضایت و دسترسی</summary>
                        <ul class="mt-2 space-y-1">
                            @foreach ($p->events as $e)
                                <li>{{ $e->label() }} · {{ \App\Support\Iran\Jalali::dateTime($e->created_at) }} · {{ collect($e->permissions)->map(fn ($s) => explode(' (', $sectionLabels[$s] ?? $s)[0])->join('، ') }}</li>
                            @endforeach
                        </ul>
                    </details>
                </x-ui.card>
            @empty
                <x-ui.card><x-ui.empty icon="users" title="کسی را دعوت نکرده‌اید" text="همراهی خانواده کاملاً اختیاری است."/></x-ui.card>
            @endforelse
        </div>
    </div>
</div>
