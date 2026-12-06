{{-- «للاطلاع فقط»: shown next to a locked action button (transfer, deposit, bill, package), with the way to get activated --}}
@if(auth()->user()?->isViewOnly())
    @php $whatsApp = preg_replace('/\D+/', '', (string) config('services.sim.support_whatsapp')); @endphp
    <div {{ $attributes->merge(['class' => 'rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-start']) }} role="note">
        <p class="text-sm font-bold text-amber-900 leading-relaxed">🔒 {{ __('messages.view_only_blocked') }}</p>
        @if($whatsApp)
            <a href="https://wa.me/{{ $whatsApp }}?text={{ rawurlencode(__('messages.view_only_whatsapp_text', ['name' => auth()->user()->name, 'email' => auth()->user()->email])) }}"
                target="_blank" rel="noopener" class="mt-1 inline-flex items-center gap-1 text-xs font-black text-emerald-700 hover:text-emerald-800 underline underline-offset-2">
                💬 {{ __('messages.view_only_banner_whatsapp') }}
            </a>
        @endif
    </div>
@endif
