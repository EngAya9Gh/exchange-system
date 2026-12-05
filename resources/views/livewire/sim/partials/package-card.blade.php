{{--
    Package card on «اختر الباقة».
    Expects: $package (SimPackage), $isSelected (bool), $instant (bool: loads automatically through kontor86).
    Artwork is inline SVG (flag motif + SIM card), so there are no image files to host.
--}}
@php
    $isEurope = $package->region === \App\Models\SimPackage::REGION_EUROPE;
    $isFast = (bool) $package->is_fast; // «⚡ سريع · Hızlı» (kontor86 HIZLI FİZİKSEL)

    // One color family per kind of package (SimPackage::cardTheme), for the card AND the SIM drawn on it,
    // so packages that look alike are told apart at a glance.
    $themes = [
        'local' => [ // Türk Telekom / Tele CARD line: the brand color (our red, or the agency's own), white SIM with a gold chip
            'header' => 'from-primary-500 via-primary-600 to-accent-800', 'glow' => 'bg-orange-300/25',
            'selected' => 'border-primary-500 ring-4 ring-primary-100', 'idle' => 'border-slate-100 hover:border-primary-200',
            'cta' => 'bg-primary-50 text-primary-700 group-hover:bg-primary-600 group-hover:text-white', 'ctaOn' => 'bg-primary-600 text-white shadow-md shadow-primary-600/30',
            'simBody' => '#ffffff', 'simBar' => '#e2e8f0', 'simMark' => '#fcd34d', 'simLine' => '#b45309',
        ],
        'fast' => [ // ⚡ HIZLI: orange, black SIM with a gold chip
            'header' => 'from-amber-400 via-orange-500 to-orange-700', 'glow' => 'bg-yellow-200/30',
            'selected' => 'border-orange-500 ring-4 ring-orange-100', 'idle' => 'border-amber-200 shadow-orange-100 hover:border-orange-300',
            'cta' => 'bg-orange-50 text-orange-700 group-hover:bg-orange-500 group-hover:text-white', 'ctaOn' => 'bg-orange-500 text-white shadow-md shadow-orange-500/30',
            'simBody' => '#0f172a', 'simBar' => '#334155', 'simMark' => '#fbbf24', 'simLine' => '#78350f',
        ],
        'local_esim' => [ // Tele CARD eSIM: violet, violet QR
            'header' => 'from-violet-500 via-purple-600 to-fuchsia-800', 'glow' => 'bg-pink-300/25',
            'selected' => 'border-violet-500 ring-4 ring-violet-100', 'idle' => 'border-slate-100 hover:border-violet-200',
            'cta' => 'bg-violet-50 text-violet-700 group-hover:bg-violet-600 group-hover:text-white', 'ctaOn' => 'bg-violet-600 text-white shadow-md shadow-violet-600/30',
            'simBody' => '#f5f3ff', 'simBar' => '#ddd6fe', 'simMark' => '#6d28d9', 'simLine' => '#6d28d9',
        ],
        'tt_esim' => [ // Türk Telekom eSIM: cyan, blue QR
            'header' => 'from-cyan-500 via-sky-600 to-blue-800', 'glow' => 'bg-cyan-200/30',
            'selected' => 'border-sky-500 ring-4 ring-sky-100', 'idle' => 'border-slate-100 hover:border-sky-200',
            'cta' => 'bg-sky-50 text-sky-700 group-hover:bg-sky-600 group-hover:text-white', 'ctaOn' => 'bg-sky-600 text-white shadow-md shadow-sky-600/30',
            'simBody' => '#ecfeff', 'simBar' => '#a5f3fc', 'simMark' => '#0369a1', 'simLine' => '#0369a1',
        ],
        'turkcell_esim' => [ // Turkcell eSIM: navy, yellow SIM with a navy QR
            'header' => 'from-blue-800 via-blue-900 to-slate-950', 'glow' => 'bg-yellow-300/30',
            'selected' => 'border-blue-800 ring-4 ring-yellow-200', 'idle' => 'border-slate-100 hover:border-yellow-300',
            'cta' => 'bg-yellow-50 text-blue-900 group-hover:bg-blue-900 group-hover:text-yellow-300', 'ctaOn' => 'bg-blue-900 text-yellow-300 shadow-md shadow-blue-900/30',
            'simBody' => '#fde047', 'simBar' => '#facc15', 'simMark' => '#1e3a8a', 'simLine' => '#1e3a8a',
        ],
        'vodafone_esim' => [ // Vodafone eSIM: wine red, white SIM with a red QR
            'header' => 'from-rose-700 via-red-800 to-stone-900', 'glow' => 'bg-rose-300/25',
            'selected' => 'border-rose-700 ring-4 ring-rose-100', 'idle' => 'border-slate-100 hover:border-rose-200',
            'cta' => 'bg-rose-50 text-rose-800 group-hover:bg-rose-700 group-hover:text-white', 'ctaOn' => 'bg-rose-700 text-white shadow-md shadow-rose-700/30',
            'simBody' => '#ffffff', 'simBar' => '#fecdd3', 'simMark' => '#be123c', 'simLine' => '#be123c',
        ],
        'esim_other' => [ // any other Turkish eSIM network: green, green QR
            'header' => 'from-emerald-500 via-teal-600 to-cyan-800', 'glow' => 'bg-lime-200/25',
            'selected' => 'border-emerald-500 ring-4 ring-emerald-100', 'idle' => 'border-slate-100 hover:border-emerald-200',
            'cta' => 'bg-emerald-50 text-emerald-700 group-hover:bg-emerald-600 group-hover:text-white', 'ctaOn' => 'bg-emerald-600 text-white shadow-md shadow-emerald-600/30',
            'simBody' => '#ecfdf5', 'simBar' => '#a7f3d0', 'simMark' => '#047857', 'simLine' => '#047857',
        ],
        'europe' => [ // Europe: blue, light-blue SIM with a yellow chip
            'header' => 'from-blue-600 via-indigo-700 to-blue-950', 'glow' => 'bg-amber-300/20',
            'selected' => 'border-blue-500 ring-4 ring-blue-100', 'idle' => 'border-slate-100 hover:border-blue-200',
            'cta' => 'bg-blue-50 text-blue-700 group-hover:bg-blue-600 group-hover:text-white', 'ctaOn' => 'bg-blue-600 text-white shadow-md shadow-blue-600/30',
            'simBody' => '#eff6ff', 'simBar' => '#bfdbfe', 'simMark' => '#facc15', 'simLine' => '#1d4ed8',
        ],
        'europe_esim' => [ // Europe eSIM: indigo, indigo QR
            'header' => 'from-indigo-500 via-violet-700 to-indigo-950', 'glow' => 'bg-amber-300/20',
            'selected' => 'border-indigo-500 ring-4 ring-indigo-100', 'idle' => 'border-slate-100 hover:border-indigo-200',
            'cta' => 'bg-indigo-50 text-indigo-700 group-hover:bg-indigo-600 group-hover:text-white', 'ctaOn' => 'bg-indigo-600 text-white shadow-md shadow-indigo-600/30',
            'simBody' => '#eef2ff', 'simBar' => '#c7d2fe', 'simMark' => '#4338ca', 'simLine' => '#4338ca',
        ],
    ];
    $theme = $themes[$package->cardTheme()] ?? $themes['local'];

    // 5-point star polygon (point up by default)
    $starPoints = function (float $cx, float $cy, float $r, float $rotation = -90): string {
        $points = [];
        for ($i = 0; $i < 10; $i++) {
            $angle = deg2rad($rotation + $i * 36);
            $length = $i % 2 === 0 ? $r : $r * 0.4;
            $points[] = round($cx + $length * cos($angle), 2) . ',' . round($cy + $length * sin($angle), 2);
        }

        return implode(' ', $points);
    };

    // What THIS buyer pays: a wholesale account («حساب جملة») sees the wholesale price, the normal one crossed out
    $shownPrice = $package->priceFor(auth()->user());
    // (an agency's user sees his agent's price only, never ours crossed out)
    $isWholesalePrice = $package->isWholesaleFor(auth()->user());
    $pricePerGb = $package->data_gb > 0 ? $shownPrice / $package->data_gb : null;

    // «🎁 عرض»: the package stays in its category and its card says so everywhere (strip, frame, price)
    $isOffer = (bool) $package->is_offer;
    $idleFrame = $isOffer ? 'border-pink-300 ring-2 ring-pink-200/80 shadow-pink-100 hover:border-pink-400' : $theme['idle'];
@endphp

<button type="button" wire:key="sim-pkg-{{ $package->id }}" wire:click="selectPackage({{ $package->id }})"
    aria-pressed="{{ $isSelected ? 'true' : 'false' }}"
    class="group relative text-start rounded-3xl bg-white border-2 overflow-hidden flex flex-col transition-all duration-300 focus:outline-none focus-visible:ring-4 focus-visible:ring-slate-200 {{ $isSelected ? $theme['selected'] . ' shadow-soft-xl -translate-y-1' : $idleFrame . ' shadow-soft hover:-translate-y-1 hover:shadow-soft-xl' }}">

    {{-- Artwork header --}}
    <div class="relative h-40 w-full bg-gradient-to-br {{ $theme['header'] }} overflow-hidden">
        {{-- Offer strip across the top (inside the header, so offer cards keep the same height) --}}
        @if($isOffer)
            <div class="absolute inset-x-0 top-0 z-10 flex h-7 items-center justify-center gap-1.5 overflow-hidden bg-gradient-to-r from-pink-500 via-rose-500 to-fuchsia-500 text-xs font-black text-white shadow-md shadow-black/10">
                <span class="absolute inset-y-0 start-6 w-8 -skew-x-12 bg-white/20 blur-[2px]" aria-hidden="true"></span>
                <span class="absolute inset-y-0 end-10 w-4 -skew-x-12 bg-white/15 blur-[1px]" aria-hidden="true"></span>
                <span class="inline-block animate-bounce [animation-duration:2.2s]" aria-hidden="true">🎁</span>
                <span>{{ __('messages.sim_offer_strip') }}</span>
                <span aria-hidden="true">✨</span>
            </div>
        @endif
        <div class="absolute -top-12 -start-10 w-40 h-40 rounded-full bg-white/10 blur-2xl"></div>
        <div class="absolute -bottom-20 end-0 w-48 h-48 rounded-full {{ $theme['glow'] }} blur-3xl"></div>

        {{-- Flag motif (fast packages: a lightning bolt with speed lines) --}}
        @if($isFast)
            <svg class="absolute -start-6 top-1/2 -translate-y-1/2 w-44 h-44 text-white/[0.16]" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                <path d="M13 2L4.09 12.6a.5.5 0 00.38.82H11l-1 8.58L18.91 11.4a.5.5 0 00-.38-.82H13l1-8.58z" />
            </svg>
            <svg class="absolute start-1/3 top-7 w-24 h-14 text-white/25" viewBox="0 0 96 56" fill="none" stroke="currentColor" stroke-linecap="round" stroke-width="4" aria-hidden="true">
                <path d="M30 10H92M8 28H80M40 46H90" />
            </svg>
        @elseif($isEurope)
            <svg class="absolute -start-12 top-1/2 -translate-y-1/2 w-48 h-48 text-yellow-300/60" viewBox="0 0 120 120" fill="currentColor" aria-hidden="true">
                @for($i = 0; $i < 12; $i++)
                    <polygon points="{{ $starPoints(60 + 40 * cos(deg2rad($i * 30)), 60 + 40 * sin(deg2rad($i * 30)), 7) }}" />
                @endfor
            </svg>
        @else
            <svg class="absolute -start-8 top-1/2 -translate-y-1/2 w-52 h-44 text-white/[0.13]" viewBox="0 0 120 100" fill="currentColor" aria-hidden="true">
                <path d="M64.25 32.34A30 30 0 1 0 64.25 67.66A24 24 0 1 1 64.25 32.34Z" />
                <polygon points="{{ $starPoints(78, 50, 11, 180) }}" />
            </svg>
        @endif

        {{-- SIM card, colored like its kind of package --}}
        <div class="absolute end-5 bottom-4 -rotate-12 transition-transform duration-300 group-hover:-rotate-6 group-hover:scale-105">
            <svg class="w-14 h-[72px] drop-shadow-[0_10px_14px_rgba(0,0,0,0.35)]" viewBox="0 0 60 78" aria-hidden="true">
                <path d="M8 1H40L59 20V69A8 8 0 0 1 51 77H8A8 8 0 0 1 0 69V9A8 8 0 0 1 8 1Z" fill="{{ $theme['simBody'] }}" />
                <rect x="9" y="9" width="18" height="3" rx="1.5" fill="{{ $theme['simBar'] }}" />
                @if($package->isEsim() && !$package->usesLinePrefix())
                    {{-- eSIM: QR-style mark instead of a chip (Turkcell / Vodafone load on 50 lines: a chip) --}}
                    <g fill="{{ $theme['simMark'] }}">
                        <rect x="12" y="28" width="11" height="11" rx="2" /><rect x="36" y="28" width="11" height="11" rx="2" /><rect x="12" y="51" width="11" height="11" rx="2" />
                        <rect x="27" y="30" width="5" height="5" rx="1" /><rect x="27" y="42" width="5" height="5" rx="1" /><rect x="36" y="45" width="5" height="5" rx="1" />
                        <rect x="42" y="53" width="5" height="5" rx="1" /><rect x="27" y="55" width="5" height="5" rx="1" />
                    </g>
                @else
                    <rect x="12" y="28" width="35" height="30" rx="5" fill="{{ $theme['simMark'] }}" />
                    <path d="M12 38H23M36 38H47M12 48H23M36 48H47M23 28V58M36 28V58" stroke="{{ $theme['simLine'] }}" stroke-opacity=".55" stroke-width="1.6" fill="none" />
                    @if($isFast)
                        <path d="M33 62L27 70h4l-2 6 7-9h-4l2-5z" fill="#fbbf24" />
                    @endif
                @endif
            </svg>
        </div>

        {{-- Network & label --}}
        <div class="absolute {{ $isOffer ? 'top-9' : 'top-3' }} inset-x-3 flex items-start justify-between gap-2">
            <div class="flex flex-wrap items-center gap-1.5 min-w-0">
                @if($isFast)
                    <span class="inline-flex items-center gap-1 whitespace-nowrap rounded-full bg-slate-900/85 text-amber-300 text-[11px] font-black px-2.5 py-1 shadow-md shadow-black/20 ring-1 ring-amber-300/40">
                        <svg class="w-3.5 h-3.5" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path d="M13 2L4.09 12.6a.5.5 0 00.38.82H11l-1 8.58L18.91 11.4a.5.5 0 00-.38-.82H13l1-8.58z"/></svg>
                        {{ __('messages.sim_fast_ribbon') }}
                    </span>
                @endif
                @if($package->network_name)
                    <span class="inline-flex items-center gap-1 rounded-full bg-white/15 backdrop-blur-sm ring-1 ring-white/25 text-white text-[11px] font-black px-2.5 py-1" title="{{ __('messages.sim_network') }}">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M8.111 16.404a5.5 5.5 0 017.778 0M12 20h.01m-7.08-7.071c3.904-3.905 10.236-3.905 14.141 0M1.394 9.393c5.857-5.857 15.355-5.857 21.213 0"></path></svg>
                        <span dir="ltr">{{ $package->network_name }}</span>
                    </span>
                @endif
            </div>
            @include('livewire.sim.partials.package-badge', ['badge' => $package->badge])
        </div>

        {{-- Data & duration --}}
        <div class="absolute bottom-4 start-4 text-white">
            <div class="text-5xl font-black leading-none tracking-tight drop-shadow-sm"><span dir="ltr">{{ $package->data_gb }}<span class="text-xl font-extrabold ms-1 opacity-90">GB</span></span></div>
            <div class="mt-2 inline-flex items-center gap-1.5 text-sm font-bold text-white/90">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path></svg>
                {{ $package->durationLabel() }}
            </div>
        </div>
    </div>

    {{-- Details --}}
    <div class="p-5 flex flex-col flex-1 w-full">
        <div class="flex flex-wrap items-center gap-1.5 mb-3">
            @php $showsAsEsim = $package->isEsim() && !$package->usesLinePrefix(); @endphp
            <span class="text-[11px] font-bold px-2.5 py-1 rounded-full {{ $showsAsEsim ? 'bg-indigo-50 text-indigo-700 ring-1 ring-indigo-100' : 'bg-amber-50 text-amber-800 ring-1 ring-amber-100' }}">
                {{ $showsAsEsim ? __('messages.sim_type_esim') : ($package->isEsim() ? __('messages.sim_type_line50') : __('messages.sim_type_physical')) }}
            </span>
            @if($instant)
                <span class="inline-flex items-center gap-1 text-[11px] font-black px-2.5 py-1 rounded-full bg-emerald-50 text-emerald-700 ring-1 ring-emerald-100">
                    <svg class="w-3.5 h-3.5" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path d="M13 2L4.09 12.6a.5.5 0 00.38.82H11l-1 8.58L18.91 11.4a.5.5 0 00-.38-.82H13l1-8.58z"/></svg>
                    {{ __('messages.sim_instant_load') }}
                </span>
            @endif
        </div>

        <div class="text-[15px] font-black text-slate-800 leading-snug">{{ $package->localized_name }}</div>
        @if($package->localized_description)
            <p class="text-xs text-slate-500 leading-relaxed mt-1 line-clamp-2">{{ $package->localized_description }}</p>
        @endif

        <div class="mt-auto pt-4">
            <div class="pt-4 border-t border-dashed border-slate-200 flex items-end justify-between gap-3">
                <div>
                    @if($isWholesalePrice)
                        <div class="inline-flex items-center gap-1 rounded-full bg-teal-50 px-2 py-0.5 text-[11px] font-black text-teal-700 ring-1 ring-teal-100">🏷️ {{ __('messages.sim_wholesale_price') }}</div>
                    @elseif($isOffer)
                        <div class="inline-flex items-center gap-1 rounded-full bg-pink-50 px-2 py-0.5 text-[11px] font-black text-pink-600 ring-1 ring-pink-100">🎁 {{ __('messages.sim_offer_price') }}</div>
                    @else
                        <div class="text-[11px] font-bold text-slate-400">{{ __('messages.sim_price') }}</div>
                    @endif
                    <div class="flex items-baseline gap-2">
                        <div class="text-2xl font-black leading-tight {{ $isWholesalePrice ? 'text-teal-700' : ($isOffer ? 'text-pink-600' : 'text-slate-900') }}"><span dir="ltr">{{ \App\Models\SimPackage::formatPrice($shownPrice) }} <span class="text-base font-extrabold {{ $isWholesalePrice ? 'text-teal-500' : ($isOffer ? 'text-pink-400' : 'text-slate-500') }}">₺</span></span></div>
                        @if($isWholesalePrice)
                            <span class="text-sm font-bold text-slate-400 line-through decoration-2 decoration-rose-400/70" dir="ltr" title="{{ __('messages.sim_normal_price') }}">{{ \App\Models\SimPackage::formatPrice($package->price) }} ₺</span>
                        @endif
                    </div>
                    @if($pricePerGb !== null && $package->data_gb > 1)
                        <div class="text-[11px] font-bold text-slate-400 mt-0.5">{{ __('messages.sim_price_per_gb', ['price' => \App\Models\SimPackage::formatPrice(round($pricePerGb))]) }}</div>
                    @endif
                </div>
                <span class="shrink-0 inline-flex items-center gap-1.5 px-4 py-2.5 rounded-xl text-sm font-black transition {{ $isSelected ? $theme['ctaOn'] : $theme['cta'] }}">
                    @if($isSelected)
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7"></path></svg>
                        {{ __('messages.sim_selected') }}
                    @else
                        {{ __('messages.sim_choose') }}
                        <svg class="w-4 h-4 rtl:-scale-x-100" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7"></path></svg>
                    @endif
                </span>
            </div>
        </div>
    </div>
</button>
