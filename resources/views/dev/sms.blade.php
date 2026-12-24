<x-layouts.base title="صندوق پیامک آزمایشی">
    <main id="main" class="mx-auto max-w-3xl px-4 py-10">
        <x-ui.alert tone="warning" title="فقط محیط توسعه">
            این صفحه پیامک‌های ارسال‌شده با درایور آزمایشی (SMS_DRIVER=fake) را نشان می‌دهد و در محیط عملیاتی وجود ندارد.
        </x-ui.alert>
        <h1 class="mt-8 mb-4 text-2xl font-extrabold">صندوق پیامک آزمایشی</h1>
        @forelse ($messages as $message)
            <div class="card mb-3 p-4">
                <div class="flex justify-between text-sm text-stone-500">
                    <span dir="ltr">{{ $message['mobile'] }}</span>
                    <span>{{ \App\Support\Iran\Jalali::dateTime(\Carbon\Carbon::parse($message['at'])) }}</span>
                </div>
                <p class="mt-2 whitespace-pre-line leading-7">{{ $message['text'] }}</p>
            </div>
        @empty
            <x-ui.empty icon="chat" title="هنوز پیامکی ارسال نشده است"/>
        @endforelse
    </main>
</x-layouts.base>
