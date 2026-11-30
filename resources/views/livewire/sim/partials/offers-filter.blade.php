{{--
    «🎁 العروض» filter button (buy screen and packages manager): lists every package on offer, from all categories.
    Expects: $count (packages on offer), $on (filter active). Calls toggleOffersOnly(). Hidden while there are no offers.
--}}
@if($count > 0 || $on)
    <button type="button" wire:click="toggleOffersOnly" aria-pressed="{{ $on ? 'true' : 'false' }}"
        class="relative shrink-0 inline-flex items-center justify-center gap-2 rounded-2xl px-4 py-2.5 text-sm font-black transition focus:outline-none focus-visible:ring-4 focus-visible:ring-pink-200
            {{ $on ? 'bg-gradient-to-r from-pink-500 to-rose-500 text-white shadow-lg shadow-pink-500/30 hover:from-pink-600 hover:to-rose-600' : 'bg-white border-2 border-pink-200 text-pink-600 hover:bg-pink-50 hover:border-pink-300' }}">
        @if(!$on)
            {{-- small live dot: there are offers to see --}}
            <span class="absolute -top-1 -end-1 flex h-3 w-3" aria-hidden="true">
                <span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-pink-400 opacity-75"></span>
                <span class="relative inline-flex h-3 w-3 rounded-full bg-pink-500"></span>
            </span>
        @endif
        <span aria-hidden="true">🎁</span>
        <span>{{ $on ? __('messages.sim_offers_filter_on') : __('messages.sim_offers_filter') }}</span>
        <span class="min-w-[22px] h-[22px] px-1.5 rounded-full text-[11px] flex items-center justify-center {{ $on ? 'bg-white text-pink-600' : 'bg-pink-500 text-white' }}">{{ $count }}</span>
        @if($on)
            <svg class="w-4 h-4 opacity-90" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M6 18L18 6M6 6l12 12"></path></svg>
        @endif
    </button>
@endif
