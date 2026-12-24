<div>
    <x-ui.page-header title="همراهی خانواده" description="آنچه اعضای خانواده‌تان برای شما به اشتراک گذاشته‌اند. این دسترسی فقط برای دیدن است."/>

    @if ($list->isEmpty())
        <x-ui.card><x-ui.empty icon="users" title="دسترسی فعالی ندارید" text="وقتی یکی از بستگان شما را دعوت کند و دعوت را بپذیرید، اطلاعات اینجا نمایش داده می‌شود."/></x-ui.card>
    @else
        @if ($list->count() > 1)
            <div class="mb-5 flex flex-wrap gap-2">
                @foreach ($list as $p)
                    <button type="button" wire:click="$set('participantId', {{ $p->id }})" @class(['rounded-xl px-4 py-2 text-sm font-semibold', 'bg-brand-700 text-white' => $current->id === $p->id, 'bg-white ring-1 ring-stone-200' => $current->id !== $p->id])>{{ $p->member->first_name }}</button>
                @endforeach
            </div>
        @endif

        <div class="grid gap-6 lg:grid-cols-3">
            <div class="space-y-4">
                @if ($data['profile'])
                    @include('members.partials.profile-card', ['profile' => $data['profile'], 'photo' => $data['photo'], 'attributeRows' => []])
                @else
                    <x-ui.card :title="$current->member->first_name"><p class="text-sm text-stone-500">اطلاعات پروفایل با شما به اشتراک گذاشته نشده است.</p></x-ui.card>
                @endif
                <button type="button" wire:click="leave({{ $current->id }})" wire:confirm="دیگر اطلاعات {{ $current->member->first_name }} را نبینید؟" class="text-sm text-stone-500 hover:text-red-700">ترک این همراهی</button>
            </div>
            <div class="space-y-6 lg:col-span-2">
                @if ($data['introductions'])
                    <x-ui.card title="وضعیت کلی درخواست‌های آشنایی">
                        <div class="grid grid-cols-3 gap-4 text-center">
                            <div><p class="text-2xl font-extrabold text-brand-800">{{ fa_num($data['introductions']['incoming']) }}</p><p class="text-xs text-stone-500">دریافتی در انتظار</p></div>
                            <div><p class="text-2xl font-extrabold text-brand-800">{{ fa_num($data['introductions']['outgoing']) }}</p><p class="text-xs text-stone-500">ارسالی در انتظار</p></div>
                            <div><p class="text-2xl font-extrabold text-emerald-700">{{ fa_num($data['introductions']['accepted']) }}</p><p class="text-xs text-stone-500">آشنایی فعال</p></div>
                        </div>
                        @if ($data['introductions']['profiles'])
                            <h3 class="mt-5 border-t border-stone-100 pt-4 text-sm font-bold">خلاصه پروفایل فرستندگان درخواست آشنایی</h3>
                            <p class="mt-1 text-xs leading-6 text-stone-500">درخواست‌های دریافتی در انتظار و آشنایی‌های فعالی که با درخواست طرف مقابل شروع شده‌اند.</p>
                            <ul class="mt-3 grid gap-3 sm:grid-cols-2">
                                @foreach ($data['introductions']['profiles'] as $sender)
                                    <li class="rounded-xl border border-stone-200 p-4">
                                        <p class="font-semibold text-stone-900">{{ $sender['first_name'] }}</p>
                                        <p class="mt-1 text-sm leading-7 text-stone-600">{{ collect([$sender['age'] ? fa_num($sender['age']).' ساله' : null, $sender['city'], $sender['education'], $sender['marital_status']])->filter()->join(' · ') }}</p>
                                    </li>
                                @endforeach
                            </ul>
                        @else
                            <p class="mt-4 text-sm text-stone-500">در حال حاضر پروفایل قابل نمایشی از فرستندگان درخواست آشنایی وجود ندارد.</p>
                        @endif
                    </x-ui.card>
                @endif
                @if ($data['answers'] !== null)
                    <x-ui.card title="پاسخ‌های پرسشنامه">
                        @forelse ($data['answers'] as [$q, $a])
                            <div class="flex flex-col gap-1 border-b border-stone-100 py-2.5 text-sm last:border-0 sm:flex-row sm:justify-between">
                                <span class="text-stone-500">{{ $q }}</span><span class="font-semibold text-stone-800">{{ $a }}</span>
                            </div>
                        @empty
                            <p class="text-sm text-stone-500">هنوز پاسخی ثبت نشده است.</p>
                        @endforelse
                    </x-ui.card>
                @endif
                <p class="text-xs leading-6 text-stone-500">پیام‌ها، اطلاعات هویتی و اطلاعات تماس هیچ‌گاه با خانواده به اشتراک گذاشته نمی‌شود.</p>
            </div>
        </div>
    @endif
</div>
