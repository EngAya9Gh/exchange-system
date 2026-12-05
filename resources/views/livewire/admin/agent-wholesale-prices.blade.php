@php
    use App\Models\SimPackage;
    $fmt = fn ($amount) => SimPackage::formatPrice($amount);
    $fieldClass = 'rounded-xl border-gray-300 focus:border-teal-500 focus:ring-teal-500 shadow-sm text-sm';
@endphp

<div class="space-y-5">
    {{-- How it works --}}
    <div class="rounded-2xl p-4 text-xs sm:text-sm leading-relaxed bg-teal-50 border border-teal-100 text-teal-900 font-bold">
        🏷️ {{ __('messages.agency_wholesale_hint') }}
    </div>

    {{-- The agent, and what he pays on the packages without a special price --}}
    @if($owner)
        <div class="flex flex-wrap items-center gap-3 rounded-2xl border border-slate-100 p-4">
            <div class="flex-1 min-w-0">
                <div class="text-sm font-black text-slate-800">👑 {{ $owner->name }} <span class="text-[11px] font-bold text-slate-400" dir="ltr">@ {{ $owner->username }}</span></div>
                <div class="text-[11px] font-bold mt-1 {{ $owner->is_wholesale ? 'text-teal-700' : 'text-amber-700' }}">
                    {{ $owner->is_wholesale ? '🏷️ ' . __('messages.agency_wholesale_owner_is_wholesale') : '⚠️ ' . __('messages.agency_wholesale_owner_not_wholesale') }}
                </div>
            </div>
            <button type="button" wire:click="toggleOwnerWholesale"
                class="shrink-0 px-3.5 py-2 rounded-xl text-xs font-black transition {{ $owner->is_wholesale ? 'bg-slate-100 text-slate-600 hover:bg-slate-200' : 'bg-teal-600 text-white hover:bg-teal-700' }}">
                🏷️ {{ $owner->is_wholesale ? __('messages.wholesale_turn_off') : __('messages.wholesale_turn_on') }}
            </button>
        </div>
    @else
        <div class="rounded-2xl p-3 bg-amber-50 border border-amber-200 text-xs font-bold text-amber-800">⚠️ {{ __('messages.agency_wholesale_no_owner') }}</div>
    @endif

    {{-- Quick fill: every package's box at once, the general wholesale price minus a discount --}}
    <div class="rounded-2xl border border-slate-100 bg-slate-50/60 p-3 sm:p-4 space-y-2">
        <div class="text-xs font-black text-slate-700">⚡ {{ __('messages.agency_prices_quick_fill_title') }}</div>
        <form wire:submit="fillFromGeneral" class="flex flex-wrap items-center gap-2">
            <span class="text-xs font-bold text-slate-600">{{ __('messages.agency_wholesale_quick_fill') }}</span>
            <input type="number" step="0.01" min="0" wire:model="fillAmount" class="{{ $fieldClass }} w-24" dir="ltr">
            <span class="text-xs font-black text-slate-500">₺</span>
            <button type="submit" class="px-3.5 py-2.5 rounded-xl text-xs font-black text-white bg-slate-800 hover:bg-slate-900 transition">{{ __('messages.agency_prices_fill') }}</button>
            <button type="button" wire:click="clearPrices" class="px-3.5 py-2.5 rounded-xl text-xs font-bold text-slate-600 bg-white border border-slate-200 hover:bg-slate-100 transition">{{ __('messages.agency_wholesale_clear') }}</button>
        </form>
        @error('fillAmount') <p class="text-rose-600 text-xs font-bold">{{ $message }}</p> @enderror
        <p class="text-[11px] text-slate-500 leading-relaxed">💡 {{ __('messages.agency_wholesale_quick_fill_example') }}</p>
    </div>

    @if (session()->has('agent_wholesale_info'))
        <div class="p-3 bg-sky-50 text-sky-800 rounded-xl border border-sky-100 text-sm font-bold">{{ session('agent_wholesale_info') }}</div>
    @endif
    @if (session()->has('agent_wholesale_success'))
        <div class="p-3 bg-green-50 text-green-700 rounded-xl border border-green-100 text-sm font-bold">{{ session('agent_wholesale_success') }}</div>
    @endif

    {{-- The prices, by category of packages --}}
    @forelse($groups as $tab => $packages)
        <div wire:key="wholesale-group-{{ $tab }}" class="rounded-2xl border border-slate-100 overflow-hidden">
            <div class="bg-slate-50 px-4 py-2.5 text-sm font-black text-slate-700">{{ SimPackage::tabFlag($tab) }} {{ __('messages.sim_tab_' . $tab) }}</div>
            <div class="hidden sm:grid grid-cols-[1fr_90px_90px_130px_110px] gap-3 px-4 pt-3 pb-1 text-[11px] font-black text-slate-400 leading-tight">
                <span>{{ __('messages.agency_prices_col_package') }}</span>
                <span>{{ __('messages.agency_prices_col_ours_admin') }}</span>
                <span>{{ __('messages.agency_wholesale_col_general') }}</span>
                <span>{{ __('messages.agency_wholesale_col_special') }}</span>
                <span>{{ __('messages.agency_wholesale_col_pays') }}</span>
            </div>
            <div class="divide-y divide-slate-50">
                @foreach($packages as $package)
                    @php
                        $row = $rows[$package->id];
                        $typed = str_replace(',', '.', (string) ($prices[(string) $package->id] ?? ''));
                        $paysNow = is_numeric($typed) && (float) $typed > 0 ? min($row['normal'], (float) $typed) : $row['default'];
                    @endphp
                    <div wire:key="wholesale-{{ $package->id }}-{{ $version }}"
                        x-data="{ v: @js($prices[(string) $package->id] ?? ''), normal: {{ $row['normal'] }}, fallback: {{ $row['default'] }}, supplier: {{ $row['supplierCost'] ?? 'null' }},
                            get special() { const n = parseFloat(String(this.v).replace(',', '.')); return isNaN(n) || n <= 0 ? null : n },
                            get pays() { return this.special === null ? this.fallback : Math.min(this.normal, this.special) } }"
                        class="grid grid-cols-3 sm:grid-cols-[1fr_90px_90px_130px_110px] gap-x-3 gap-y-1.5 items-center px-4 py-3">
                        <div class="col-span-3 sm:col-span-1 font-bold text-slate-800 text-sm">{{ $package->localized_name }}</div>
                        <div class="text-xs text-slate-500"><span class="sm:hidden text-[10px] text-slate-400">{{ __('messages.agency_prices_col_ours_admin') }}: </span><span dir="ltr">{{ $fmt($row['normal']) }} ₺</span></div>
                        <div class="text-xs font-bold text-teal-700"><span class="sm:hidden text-[10px] font-bold text-slate-400">{{ __('messages.agency_wholesale_col_general') }}: </span>@if($row['general'] !== null)<span dir="ltr">{{ $fmt($row['general']) }} ₺</span>@else<span class="text-slate-300">—</span>@endif</div>
                        <div class="sm:hidden"></div>
                        <div class="col-span-2 sm:col-span-1">
                            <input type="text" inputmode="decimal" wire:model="prices.{{ $package->id }}" x-on:input="v = $event.target.value"
                                placeholder="{{ $fmt($row['default']) }}" dir="ltr"
                                class="block w-full {{ $fieldClass }} font-black @error('prices.' . $package->id) border-rose-400 @enderror">
                            @error('prices.' . $package->id) <p class="text-rose-600 text-[10px] font-bold mt-1">{{ $message }}</p> @enderror
                        </div>
                        <div class="text-xs font-black" :class="special !== null ? 'text-teal-700' : 'text-slate-500'">
                            <span class="sm:hidden text-[10px] font-bold text-slate-400">{{ __('messages.agency_wholesale_col_pays') }}: </span>
                            <span dir="ltr" x-text="(Math.round(pays * 100) / 100).toFixed(2).replace(/\.00$/, '') + ' ₺'">{{ $fmt($paysNow) }} ₺</span>
                            <div x-show="special !== null" x-cloak class="text-[10px] font-bold text-teal-600 leading-tight">{{ __('messages.agency_wholesale_special_badge') }}</div>
                            <div x-show="supplier !== null && pays < supplier" x-cloak class="text-[10px] font-bold text-rose-600 leading-tight">{{ __('messages.agency_wholesale_below_supplier', ['cost' => $row['supplierCost'] !== null ? $fmt($row['supplierCost']) : '']) }}</div>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    @empty
        <div class="text-center text-slate-400 py-10 font-bold">{{ __('messages.agency_prices_none') }}</div>
    @endforelse

    @if($groups->isNotEmpty())
        <div class="sticky bottom-4 z-10 flex justify-end">
            <button type="button" wire:click="savePrices" wire:loading.attr="disabled"
                class="px-6 py-3 rounded-2xl text-sm font-black text-white bg-teal-600 hover:bg-teal-700 shadow-lg transition disabled:opacity-60">
                💾 {{ __('messages.agency_wholesale_save') }}
            </button>
        </div>
    @endif
</div>
