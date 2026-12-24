{{--
  Alpine modal bound to a Livewire boolean property:
  <x-ui.modal model="showSuspend" title="…"> … <x-slot:footer>…</x-slot:footer></x-ui.modal>

  Layout: the panel never grows past the viewport (90% of the visible height on larger screens,
  nearly the whole screen on phones and on short landscape screens). The header and the footer
  with the action buttons stay in place; only the body between them scrolls, so the last field
  and every button stay reachable. Put the buttons in the footer slot (a submit button there
  points at its form with form="…"). Do not give the body content its own height limit or
  scroll box: that would add a second scrollbar.
--}}
@props(['model', 'title', 'maxWidth' => 'max-w-lg'])
<div x-data="{ open: @entangle($model) }" x-show="open" x-cloak
    x-init="$watch('open', (value) => value && $nextTick(() => { $refs.body.scrollTop = 0 }))"
    x-on:keydown.escape.stop="open = false"
    class="fixed inset-0 z-50 flex items-end justify-center p-2 sm:items-center sm:p-4 [@media(max-height:30rem)]:items-center [@media(max-height:30rem)]:p-2"
    role="dialog" aria-modal="true" aria-label="{{ $title }}" data-modal>
    <div x-show="open" x-transition.opacity class="absolute inset-0 bg-stone-900/50 backdrop-blur-[2px]" x-on:click="open = false"></div>
    <div x-show="open" x-transition x-trap.noscroll="open"
        class="relative flex max-h-[calc(100dvh-1rem)] w-full {{ $maxWidth }} flex-col overflow-hidden rounded-2xl bg-white shadow-(--shadow-raised) sm:max-h-[90dvh] [@media(max-height:30rem)]:max-h-[calc(100dvh-1rem)]">
        <div class="flex shrink-0 items-center justify-between gap-3 border-b border-stone-100 px-5 py-4 [@media(max-height:30rem)]:py-2.5">
            <h2 class="min-w-0 font-bold text-stone-900 wrap-break-word">{{ $title }}</h2>
            <button type="button" class="shrink-0 rounded-lg p-1 text-stone-400 hover:bg-stone-100 hover:text-stone-700" x-on:click="open = false" aria-label="بستن"><x-ui.icon name="x"/></button>
        </div>
        <div x-ref="body" data-modal-body class="min-h-0 flex-1 overflow-x-hidden overflow-y-auto overscroll-contain px-5 py-5 wrap-break-word">{{ $slot }}</div>
        @isset($footer)
            <div class="flex shrink-0 flex-wrap justify-end gap-2 border-t border-stone-100 bg-stone-50/60 px-5 py-3 [@media(max-height:30rem)]:py-2">{{ $footer }}</div>
        @endisset
    </div>
</div>
