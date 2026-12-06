{{-- «للاطلاع فقط»: an account registered by the visitor sees everything; ordering opens once our team activates it --}}
@if(auth()->user()?->isViewOnly())
    @php $whatsApp = preg_replace('/\D+/', '', (string) config('services.sim.support_whatsapp')); @endphp
    <div {{ $attributes->merge(['class' => 'rounded-[24px] border border-amber-200 bg-amber-50 p-5 sm:p-6 flex flex-col sm:flex-row sm:items-center gap-4 text-start']) }}
        dir="{{ app()->getLocale() == 'ar' ? 'rtl' : 'ltr' }}">
        <div class="flex-1 min-w-0">
            <div class="text-base font-black text-amber-900">👁️ {{ __('messages.view_only_banner_title') }}</div>
            <p class="mt-1 text-sm font-semibold text-amber-800 leading-relaxed">{{ __('messages.view_only_banner_text') }}</p>
        </div>
        @if($whatsApp)
            <a href="https://wa.me/{{ $whatsApp }}?text={{ rawurlencode(__('messages.view_only_whatsapp_text', ['name' => auth()->user()->name, 'email' => auth()->user()->email])) }}"
                target="_blank" rel="noopener"
                class="shrink-0 inline-flex items-center justify-center gap-2 px-5 py-3 rounded-xl text-sm font-black text-white bg-emerald-600 hover:bg-emerald-700 shadow-sm transition">
                💬 {{ __('messages.view_only_banner_whatsapp') }}
            </a>
        @endif
    </div>
@endif
