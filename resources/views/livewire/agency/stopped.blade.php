{{-- «لوحة الوكالة» while the admin has stopped the agency (2026-12-08): its users cannot sign in; the owner's own account works as usual --}}
<div class="py-6 sm:py-10" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
    <div class="max-w-2xl mx-auto px-4 sm:px-6">
        <div class="bg-white rounded-[24px] shadow-soft border border-slate-50 p-6 sm:p-10 text-center">
            <x-brand-logo :agency="$agency" class="h-12 mx-auto" />
            <div class="mt-6 mx-auto w-16 h-16 rounded-2xl bg-amber-50 text-3xl flex items-center justify-center" aria-hidden="true">⏸️</div>
            <h1 class="mt-4 text-xl sm:text-2xl font-black text-slate-800">{{ __('messages.agency_panel_stopped_title') }}</h1>
            <p class="mt-3 text-sm text-slate-600 leading-relaxed">{{ __('messages.agency_panel_stopped_body') }}</p>
            <a href="{{ route('apps') }}" class="mt-6 inline-flex px-6 py-3 rounded-xl text-sm font-black text-white bg-primary-600 hover:bg-primary-700 shadow-sm transition">{{ __('messages.change_system') }}</a>
        </div>
    </div>
</div>
