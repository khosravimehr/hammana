<x-layouts.public title="به‌روزرسانی قوانین">
    <section class="mx-auto max-w-3xl px-4 py-12 sm:px-6">
        <h1 class="text-2xl font-extrabold text-stone-900 sm:text-3xl">قوانین هم‌مانا به‌روز شده است</h1>
        <p class="mt-3 leading-8 text-stone-600">برای ادامه استفاده از هم‌مانا، لطفاً تغییرات زیر را بخوانید و بپذیرید.</p>

        <div class="mt-8 space-y-5">
            @foreach ($documents as $document)
                <article class="card p-6">
                    <p class="text-sm font-semibold text-gold-700">نسخه {{ fa_num($document->version) }} · از {{ fa_date($document->published_at) }}</p>
                    <h2 class="mt-1 text-lg font-bold text-stone-900">{{ branded_text($document->title) }}</h2>
                    @if ($document->change_summary)
                        <p class="mt-3 whitespace-pre-line text-sm leading-7 text-stone-700">{{ $document->change_summary }}</p>
                    @endif
                    <a href="{{ route($document->type === 'terms' ? 'legal.terms' : 'legal.privacy') }}" target="_blank" rel="noopener" class="mt-3 inline-flex items-center gap-1 text-sm font-semibold text-brand-700 hover:underline">خواندن متن کامل<x-ui.icon name="chevron-left" class="size-4"/></a>
                </article>
            @endforeach
        </div>

        <form method="POST" action="{{ route('legal.accept') }}" class="card mt-6 space-y-4 p-6">
            @csrf
            <label class="flex items-start gap-2.5 text-sm leading-7 text-stone-700">
                <input type="checkbox" name="accept" value="1" class="mt-1.5 size-4 rounded border-stone-300 text-brand-700">
                متن‌های به‌روزشده را خواندم و می‌پذیرم.
            </label>
            @error('accept')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
            <div class="flex flex-wrap items-center gap-3">
                <x-ui.button type="submit">پذیرش و ادامه</x-ui.button>
                <a href="{{ route('account.security') }}" class="text-sm font-semibold text-stone-600 hover:underline">نمی‌پذیرم؛ غیرفعال‌سازی یا حذف حساب</a>
            </div>
        </form>
        <form method="POST" action="{{ route('logout') }}" class="mt-4">
            @csrf
            <button type="submit" class="text-sm text-stone-500 hover:underline">خروج از حساب</button>
        </form>
    </section>
</x-layouts.public>
