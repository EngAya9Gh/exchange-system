{{--
    «للاطلاع فقط»: stands in for an action button (send, deposit, inquire, pay, order). Not the real button with "disabled":
    wire:loading.attr="disabled" removes that attribute after any request. This one has no action at all.
--}}
<button type="button" disabled aria-disabled="true"
    {{ $attributes->merge(['class' => 'inline-flex items-center justify-center gap-2 rounded-xl px-6 py-3 text-sm font-black text-slate-500 bg-slate-200 border border-slate-300 cursor-not-allowed']) }}>
    🔒 {{ __('messages.view_only_locked_button') }}
</button>
