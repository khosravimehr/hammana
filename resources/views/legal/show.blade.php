<x-layouts.public :title="branded_text($document->title)">
    <article class="mx-auto max-w-3xl px-4 py-12 sm:px-6">
        <p class="text-sm font-semibold text-gold-700">نسخه {{ fa_num($document->version) }} · از {{ fa_date($document->published_at) }}</p>
        <h1 class="mt-2 text-3xl font-extrabold text-stone-900">{{ branded_text($document->title) }}</h1>
        <div class="card prose-legal mt-8 p-6 sm:p-10">
            {!! $document->html() !!}
        </div>
    </article>
</x-layouts.public>
