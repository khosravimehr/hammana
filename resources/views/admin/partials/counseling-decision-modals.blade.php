{{-- Decision and document-rejection modals for ReviewsCounselingApplication components. --}}
@php $decisionLabels = \App\Modules\Admin\Livewire\CounselingCenterReview::DECISIONS; @endphp
<x-ui.modal model="showDecision" :title="$decision !== '' ? ($decisionLabels[$decision] ?? 'تصمیم') : 'تصمیم'">
    <form id="decision-form" wire:submit="decide" class="space-y-4" novalidate>
        @if ($decision === 'approve')
            <p class="text-sm leading-7 text-stone-600">پس از تأیید، {{ ($subject ?? "") === "center" ? 'مرکز می‌تواند مشاوران خود را ثبت کند' : 'مشاور با داشتن روش مشاوره و ساعات کاری برای رزرو اعضا نمایش داده می‌شود' }}.</p>
        @endif
        <x-ui.textarea name="message" :label="in_array($decision, ['request_info', 'reject', 'suspend'], true) ? 'پیام برای متقاضی (الزامی)' : 'پیام برای متقاضی (اختیاری)'" rows="3" maxlength="1000"
            :hint="$decision === 'request_info' ? 'بنویسید چه اطلاعات یا مدرکی لازم است؛ متقاضی پس از اصلاح دوباره ارسال می‌کند.' : null"/>
        <x-ui.textarea name="internal" label="یادداشت داخلی (فقط برای کارکنان هم‌مانا)" rows="2" maxlength="1000"/>
    </form>
    <x-slot:footer>
        <x-ui.button variant="secondary" size="sm" x-on:click="open = false">انصراف</x-ui.button>
        <x-ui.button type="submit" form="decision-form" size="sm" :variant="in_array($decision, ['reject', 'suspend'], true) ? 'danger' : 'primary'" target="decide">ثبت تصمیم</x-ui.button>
    </x-slot:footer>
</x-ui.modal>

<x-ui.modal model="showDocReject" title="رد مدرک">
    <form id="doc-reject-form" wire:submit="rejectDocument" novalidate>
        <x-ui.textarea name="docNote" label="دلیل (به متقاضی نمایش داده می‌شود)" rows="3" maxlength="500"/>
    </form>
    <x-slot:footer>
        <x-ui.button variant="secondary" size="sm" x-on:click="open = false">انصراف</x-ui.button>
        <x-ui.button type="submit" form="doc-reject-form" size="sm" variant="danger" target="rejectDocument">رد مدرک</x-ui.button>
    </x-slot:footer>
</x-ui.modal>
