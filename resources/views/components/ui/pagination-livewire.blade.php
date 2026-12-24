{{-- Livewire pagination (see App\Support\Livewire\WithZaryabPagination). --}}
@if ($paginator->hasPages())
    <nav role="navigation" aria-label="صفحه‌بندی" class="flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-stone-500">
            نمایش {{ fa_num($paginator->firstItem()) }} تا {{ fa_num($paginator->lastItem()) }} از {{ fa_num($paginator->total()) }}
        </p>
        <div class="flex items-center gap-1">
            @php
                $isLivewire = true;
                $pageName = $paginator->getPageName();
                $btn = 'inline-flex h-9 min-w-9 items-center justify-center rounded-lg px-3 text-sm font-semibold transition';
            @endphp
            @if ($paginator->onFirstPage())
                <span class="{{ $btn }} text-stone-300">قبلی</span>
            @elseif ($isLivewire)
                <button type="button" wire:click="previousPage('{{ $pageName }}')" class="{{ $btn }} text-stone-700 hover:bg-stone-100">قبلی</button>
            @else
                <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="{{ $btn }} text-stone-700 hover:bg-stone-100">قبلی</a>
            @endif

            @foreach ($elements as $element)
                @if (is_string($element))
                    <span class="{{ $btn }} text-stone-400">…</span>
                @endif
                @if (is_array($element))
                    @foreach ($element as $page => $url)
                        @if ($page == $paginator->currentPage())
                            <span aria-current="page" class="{{ $btn }} bg-brand-700 text-white">{{ fa_num($page) }}</span>
                        @elseif ($isLivewire)
                            <button type="button" wire:click="gotoPage({{ $page }}, '{{ $pageName }}')" class="{{ $btn }} text-stone-700 hover:bg-stone-100">{{ fa_num($page) }}</button>
                        @else
                            <a href="{{ $url }}" class="{{ $btn }} text-stone-700 hover:bg-stone-100">{{ fa_num($page) }}</a>
                        @endif
                    @endforeach
                @endif
            @endforeach

            @if ($paginator->hasMorePages())
                @if ($isLivewire)
                    <button type="button" wire:click="nextPage('{{ $pageName }}')" class="{{ $btn }} text-stone-700 hover:bg-stone-100">بعدی</button>
                @else
                    <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="{{ $btn }} text-stone-700 hover:bg-stone-100">بعدی</a>
                @endif
            @else
                <span class="{{ $btn }} text-stone-300">بعدی</span>
            @endif
        </div>
    </nav>
@endif
