<x-layouts.base title="درگاه آزمایشی">
    <main class="mx-auto mt-16 max-w-md px-4">
        <div class="card p-6">
            <p class="rounded-lg bg-gold-50 px-3 py-2 text-sm text-gold-800">درگاه آزمایشی محیط توسعه — پولی جابه‌جا نمی‌شود.</p>
            <h1 class="mt-5 text-xl font-extrabold text-stone-900">پرداخت {{ fa_money($payment->amount_rial) }}</h1>
            <p class="mt-1 text-sm text-stone-500" dir="ltr">{{ $payment->authority }}</p>
            <form method="POST" action="{{ route('dev.bank.settle', $payment->authority) }}" class="mt-6 grid grid-cols-2 gap-3">
                @csrf
                <x-ui.button type="submit" name="action" value="pay" icon="check">پرداخت موفق</x-ui.button>
                <x-ui.button type="submit" name="action" value="cancel" variant="secondary">انصراف</x-ui.button>
            </form>
        </div>
    </main>
</x-layouts.base>
