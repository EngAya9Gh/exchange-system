@php
    $isRtl = app()->getLocale() === 'ar';
    $data = fn (float $mb) => \App\Services\SimBalanceLookupService::formatData($mb);
    $whatsApp = 'https://wa.me/' . (\App\Support\Brand::agency() ? \App\Support\Brand::whatsapp() : preg_replace('/\D+/', '', (string) config('services.sim.support_whatsapp')))
        . '?text=' . rawurlencode(__('messages.sim_public_whatsapp_text'));
    $languages = ['ar' => 'العربية', 'tr' => 'Türkçe'];
@endphp

<div class="min-h-screen bg-slate-900 font-sans {{ $isRtl ? 'text-right' : 'text-left' }}" dir="{{ $isRtl ? 'rtl' : 'ltr' }}"
    style="background-image: radial-gradient(circle at top right, #1e293b 0%, #0f172a 100%);">

    <div class="fixed inset-0 overflow-hidden pointer-events-none z-0">
        <div class="absolute -top-40 -right-40 w-96 h-96 bg-primary-600/20 rounded-full blur-3xl animate-pulse"></div>
        <div class="absolute top-1/3 -left-20 w-72 h-72 bg-accent-500/10 rounded-full blur-3xl"></div>
    </div>

    {{-- Header --}}
    <nav class="relative z-10 px-4 sm:px-6 py-5 flex justify-between items-center gap-3 max-w-6xl mx-auto">
        <a href="{{ route('sims.balance', \App\Support\Brand::linkParams()) }}" class="shrink-0">
            <x-brand-logo class="h-14 sm:h-20 drop-shadow-xl {{ \App\Support\Brand::agency() ? '' : 'brightness-200' }}" :dark="true" />
        </a>
        <div class="flex items-center gap-2 sm:gap-3">
            <div class="flex bg-white/10 border border-white/15 rounded-xl p-1">
                @foreach($languages as $code => $label)
                    <a href="{{ LaravelLocalization::getLocalizedURL($code, null, [], true) }}" hreflang="{{ $code }}"
                        class="px-2.5 sm:px-3 py-1.5 rounded-lg text-xs sm:text-sm font-bold transition {{ app()->getLocale() === $code ? 'bg-white text-slate-900' : 'text-white/80 hover:text-white' }}">{{ $label }}</a>
                @endforeach
            </div>
            <a href="{{ route('login', \App\Support\Brand::linkParams()) }}" class="px-3 sm:px-5 py-2.5 bg-white/10 hover:bg-white/20 border border-white/20 text-white text-xs sm:text-sm font-bold rounded-xl backdrop-blur-md transition-all whitespace-nowrap">
                {{ __('messages.sim_public_dealer') }}
            </a>
        </div>
    </nav>

    <main class="relative z-10 max-w-6xl mx-auto px-4 sm:px-6 pb-16">
        {{-- Hero --}}
        <div class="text-center pt-4 pb-8 sm:pb-10">
            <span class="inline-block py-1.5 px-4 rounded-full bg-primary-500/20 text-primary-300 text-xs font-bold border border-primary-500/30 mb-5" dir="ltr">📶 Tele CARD · eSIM</span>
            <h1 class="text-3xl sm:text-5xl font-black text-white leading-tight mb-4">{{ __('messages.sim_public_title') }}</h1>
            <p class="text-base sm:text-lg text-slate-300 max-w-2xl mx-auto leading-relaxed font-medium">{{ __('messages.sim_public_subtitle') }}</p>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            {{-- Our own form, answered through our server: the page never loads or names the supplier --}}
            <section class="lg:col-span-2 lg:order-2 space-y-6">
                {{-- How to: three steps in one row above the search --}}
                <div class="bg-white/5 border border-white/10 rounded-[28px] p-5 sm:p-6 backdrop-blur-md">
                    <h2 class="text-lg font-black text-white mb-4">{{ __('messages.sim_public_how') }}</h2>
                    <ol class="grid grid-cols-1 sm:grid-cols-3 gap-3 sm:gap-4">
                        @foreach(['sim_public_step1', 'sim_public_step2', 'sim_public_step3'] as $i => $step)
                            <li class="flex items-start gap-3 sm:flex-col sm:gap-2 sm:rounded-2xl sm:bg-white/5 sm:p-4">
                                <span class="shrink-0 w-7 h-7 rounded-full bg-primary-500 text-white text-sm font-black flex items-center justify-center">{{ $i + 1 }}</span>
                                <span class="text-sm text-slate-300 leading-relaxed pt-0.5 sm:pt-0">{{ __("messages.{$step}") }}</span>
                            </li>
                        @endforeach
                    </ol>
                </div>

                <div class="bg-white rounded-[28px] shadow-2xl p-6 sm:p-8 text-slate-800">
                    <form wire:submit="check" class="space-y-4">
                        <label for="sim-code" class="block text-sm font-black text-slate-700">{{ __('messages.sim_public_code_label') }}</label>
                        <div class="flex flex-col sm:flex-row gap-3">
                            <input id="sim-code" wire:model="code" type="text" inputmode="text" autocomplete="off" dir="ltr" maxlength="40"
                                placeholder="{{ __('messages.sim_public_code_placeholder') }}"
                                class="flex-1 min-w-0 rounded-xl border-slate-300 bg-slate-50 px-4 py-3.5 text-lg font-bold tracking-wider text-start focus:border-primary-500 focus:ring-primary-500">
                            <button type="submit" wire:loading.attr="disabled" wire:target="check"
                                class="shrink-0 inline-flex items-center justify-center gap-2 px-8 py-3.5 rounded-xl bg-primary-600 hover:bg-primary-700 text-white font-black text-base shadow-sm transition disabled:opacity-60">
                                <span wire:loading.remove wire:target="check">🔎 {{ __('messages.sim_public_check_button') }}</span>
                                <span wire:loading wire:target="check">{{ __('messages.sim_public_checking') }}</span>
                            </button>
                        </div>
                    </form>

                    @if($error !== '')
                        <div class="mt-5 rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-bold text-rose-700" role="alert">{{ $error }}</div>
                    @endif

                    @if($result)
                        @php $percent = $result['total_mb'] > 0 ? (int) round(min(100, $result['remaining_mb'] * 100 / $result['total_mb'])) : 0; @endphp
                        <div class="mt-6 rounded-2xl border border-slate-200 bg-slate-50 p-5 sm:p-6 space-y-5" wire:key="sim-balance-result">
                            @if($result['package'] !== '')
                                <div>
                                    <div class="text-xs font-bold text-slate-500">{{ __('messages.sim_public_result_package') }}</div>
                                    <div class="mt-1 text-lg font-black text-slate-900" dir="auto">{{ $result['package'] }}</div>
                                </div>
                            @endif
                            <div>
                                <div class="flex items-end justify-between gap-3">
                                    <div>
                                        <div class="text-xs font-bold text-slate-500">{{ __('messages.sim_public_result_data') }}</div>
                                        <div class="mt-1 text-3xl font-black text-primary-600" dir="ltr">{{ $data($result['remaining_mb']) }}</div>
                                    </div>
                                    @if($result['total_mb'] > 0)
                                        <div class="text-sm font-bold text-slate-500">{{ __('messages.sim_public_result_of', ['total' => $data($result['total_mb'])]) }}</div>
                                    @endif
                                </div>
                                @if($result['total_mb'] > 0)
                                    <div class="mt-3 h-3 rounded-full bg-slate-200 overflow-hidden" role="progressbar" aria-valuenow="{{ $percent }}" aria-valuemin="0" aria-valuemax="100">
                                        <div class="h-full rounded-full {{ $percent > 20 ? 'bg-emerald-500' : 'bg-amber-500' }}" style="width: {{ $percent }}%"></div>
                                    </div>
                                @endif
                            </div>
                            <div class="flex items-center justify-between gap-3 border-t border-slate-200 pt-4">
                                <div class="text-sm font-bold text-slate-500">{{ __('messages.sim_public_result_days') }}</div>
                                <div class="text-2xl font-black {{ $result['days'] > 3 ? 'text-slate-900' : 'text-amber-600' }}">{{ __('messages.sim_public_days_value', ['count' => $result['days']]) }}</div>
                            </div>
                        </div>
                    @endif
                </div>
            </section>

            {{-- Call to action + the page's code (the how-to sits above the search, 2026-12-11: a balanced page, the code higher) --}}
            <aside class="lg:order-1 space-y-6">
                <div class="rounded-[28px] p-6 bg-gradient-to-br from-primary-600 to-accent-500 shadow-xl">
                    <h2 class="text-lg font-black text-white">{{ __('messages.sim_public_buy_title') }}</h2>
                    <p class="text-sm text-white/85 mt-2 leading-relaxed">{{ __('messages.sim_public_buy_desc') }}</p>
                    <a href="{{ $whatsApp }}" target="_blank" rel="noopener noreferrer"
                        class="mt-5 w-full inline-flex items-center justify-center gap-2 py-3 rounded-xl bg-white text-emerald-700 font-black text-sm shadow-lg hover:bg-emerald-50 transition">
                        <svg class="w-5 h-5" viewBox="0 0 24 24" fill="currentColor"><path d="M17.47 14.38c-.3-.15-1.76-.87-2.03-.97-.27-.1-.47-.15-.67.15-.2.3-.77.97-.94 1.17-.17.2-.35.22-.65.07-.3-.15-1.26-.46-2.4-1.48-.89-.79-1.49-1.77-1.66-2.07-.17-.3-.02-.46.13-.61.13-.13.3-.35.45-.52.15-.17.2-.3.3-.5.1-.2.05-.37-.03-.52-.07-.15-.67-1.61-.92-2.21-.24-.58-.49-.5-.67-.51h-.57c-.2 0-.52.07-.79.37-.27.3-1.04 1.02-1.04 2.48s1.07 2.88 1.21 3.08c.15.2 2.1 3.2 5.08 4.49.71.31 1.26.49 1.69.62.71.23 1.36.2 1.87.12.57-.08 1.76-.72 2.01-1.41.25-.7.25-1.29.17-1.41-.07-.12-.27-.2-.57-.35zM12 2a10 10 0 00-8.6 15.1L2 22l5-1.3A10 10 0 1012 2z"/></svg>
                        {{ __('messages.sim_public_whatsapp') }}
                    </a>
                </div>

                {{-- «رمز الصفحة» (2026-12-11): scanning it opens this page (public/qrcode_sim_balance_{ar,tr}.png, made for
                     vcmoneytransfer.com). Ours only: on an agency's link the page shows the agency's number, so no code of ours. --}}
                @php $qrFile = 'qrcode_sim_balance_' . app()->getLocale() . '.png'; @endphp
                @if(!\App\Support\Brand::agency() && is_file(public_path($qrFile)))
                    <div class="bg-white/5 border border-white/10 rounded-[28px] p-6 backdrop-blur-md" x-data="{ copied: false }">
                        <h2 class="text-lg font-black text-white">{{ __('messages.sim_public_share_title') }}</h2>
                        <p class="text-sm text-slate-300 mt-2 leading-relaxed">{{ __('messages.sim_public_share_desc') }}</p>
                        <div class="mt-5 flex items-center gap-4">
                            <div class="relative shrink-0 w-40 h-40 rounded-2xl bg-white p-1.5 shadow-lg">
                                <img src="{{ asset($qrFile) }}" alt="{{ __('messages.sim_public_share_alt') }}" width="1100" height="1100" loading="lazy"
                                    class="w-full h-full" style="image-rendering: pixelated">
                                <span class="absolute inset-0 m-auto w-10 h-10 rounded-xl bg-white p-1 shadow" aria-hidden="true">
                                    <img src="{{ asset('logo.png?v=2') }}" alt="" class="w-full h-full object-contain">
                                </span>
                            </div>
                            <div class="flex-1 min-w-0 flex flex-col gap-2">
                                <a href="{{ asset($qrFile) }}" download="qr-sim-balance-{{ app()->getLocale() }}.png"
                                    class="inline-flex items-center justify-center gap-1.5 py-2.5 px-2 rounded-xl bg-white/10 hover:bg-white/20 border border-white/15 text-white text-sm font-bold transition">
                                    ⬇️ {{ __('messages.sim_public_share_download') }}
                                </a>
                                <button type="button" @click="navigator.clipboard.writeText(@js(route('sims.balance'))); copied = true; setTimeout(() => copied = false, 2000)"
                                    class="inline-flex items-center justify-center gap-1.5 py-2.5 px-2 rounded-xl bg-white/10 hover:bg-white/20 border border-white/15 text-white text-sm font-bold transition">
                                    <span x-show="!copied">🔗 {{ __('messages.sim_public_share_copy') }}</span>
                                    <span x-show="copied" style="display: none">{{ __('messages.sim_public_share_copied') }}</span>
                                </button>
                            </div>
                        </div>
                    </div>
                @endif
            </aside>
        </div>
    </main>
</div>
