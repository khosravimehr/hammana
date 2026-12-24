{{-- Livewire previous/next pagination without a total count (large, growing tables such as the audit log). --}}
@if ($paginator->hasPages())
    @php
        $pageName = $paginator->getPageName();
        $btn = 'inline-flex h-9 min-w-9 items-center justify-center rounded-lg px-3 text-sm font-semibold transition';
    @endphp
    <nav role="navigation" aria-label="صفحه‌بندی" class="flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-stone-500">صفحه {{ fa_num($paginator->currentPage()) }}</p>
        <div class="flex items-center gap-1">
            @if ($paginator->onFirstPage())
                <span class="{{ $btn }} text-stone-300">قبلی</span>
            @else
                <button type="button" wire:click="previousPage('{{ $pageName }}')" class="{{ $btn }} text-stone-700 hover:bg-stone-100">قبلی</button>
            @endif
            @if ($paginator->hasMorePages())
                <button type="button" wire:click="nextPage('{{ $pageName }}')" class="{{ $btn }} text-stone-700 hover:bg-stone-100">بعدی</button>
            @else
                <span class="{{ $btn }} text-stone-300">بعدی</span>
            @endif
        </div>
    </nav>
@endif
