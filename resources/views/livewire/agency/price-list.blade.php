@php
    use App\Models\SimPackage;
    $fmt = fn ($amount) => SimPackage::formatPrice($amount);
    $fieldClass = 'rounded-xl border-gray-300 focus:border-primary-500 focus:ring-primary-500 shadow-sm text-sm';
    $inputClass = 'block w-full ' . $fieldClass;
    $generalCount = max(0, $membersCount - $levels->where('is_default', false)->sum('users_count'));
    // Our admin sees the same screen in words that cannot be taken for the agent's own (wholesale) price with us
    $adminWords = ['agency_prices_hint', 'agency_prices_general_hint', 'agency_prices_col_ours', 'agency_prices_col_cost', 'agency_prices_col_yours', 'agency_prices_col_profit', 'agency_prices_quick_fill', 'agency_prices_quick_fill_example', 'agency_prices_below_cost', 'agency_prices_save'];
    $say = fn (string $key) => __('messages.' . $key . ($asAdmin && in_array($key, $adminWords, true) ? '_admin' : ''));
@endphp

<div class="space-y-5">
    {{-- How it works --}}
    <div class="rounded-2xl p-4 text-xs sm:text-sm leading-relaxed {{ $asAdmin ? 'bg-amber-50 border border-amber-200 text-amber-900 font-bold' : 'bg-primary-50/70 border border-primary-100 text-slate-700' }}">
        {{ $asAdmin ? '⚠️' : '💡' }} {{ $say('agency_prices_hint') }}
        @if(!$owner)
            <div class="mt-2 font-bold text-amber-700">⚠️ {{ __('messages.agency_prices_no_owner') }}</div>
        @endif
    </div>

    {{-- Price categories --}}
    <div>
        <div class="text-xs font-black text-slate-500 mb-2">{{ __('messages.agency_prices_levels') }}</div>
        <div class="flex flex-wrap items-center gap-2">
            @foreach($levels as $option)
                <button type="button" wire:click="selectLevel({{ $option->id }})" wire:key="level-{{ $option->id }}"
                    class="inline-flex items-center gap-2 rounded-xl border-2 px-3.5 py-2 text-sm font-black transition {{ $option->id === $level->id ? 'border-primary-500 bg-primary-50 text-primary-700' : 'border-slate-100 bg-white text-slate-600 hover:border-slate-200' }}">
                    <span>{{ $option->is_default ? '🌐 ' . __('messages.agency_prices_general') : '⭐ ' . $option->name }}</span>
                    <span class="rounded-full bg-white/80 border border-slate-200 px-2 py-0.5 text-[10px] font-bold text-slate-500">{{ __('messages.agency_prices_users_count', ['count' => $option->is_default ? $generalCount : $option->users_count]) }}</span>
                </button>
            @endforeach
            <form wire:submit="createLevel" class="flex items-center gap-2">
                <input type="text" wire:model="newLevelName" maxlength="60" placeholder="{{ __('messages.agency_prices_level_placeholder') }}" class="{{ $fieldClass }} w-56 max-w-full">
                <button type="submit" class="shrink-0 px-3.5 py-2.5 rounded-xl text-xs font-black text-primary-700 bg-primary-50 hover:bg-primary-100 border border-primary-100 transition">＋ {{ __('messages.agency_prices_add_level') }}</button>
            </form>
        </div>
        @error('newLevelName') <p class="text-rose-600 text-xs font-bold mt-1.5">{{ $message }}</p> @enderror
    </div>

    {{-- The category shown: who is in it --}}
    <div class="rounded-2xl border border-slate-100 p-4 space-y-3">
        <p class="text-xs font-bold text-slate-500">{{ $level->is_default ? $say('agency_prices_general_hint') : __('messages.agency_prices_level_hint') }}</p>

        @if(!$level->is_default)
            <div class="flex flex-wrap items-center gap-2">
                <input type="text" wire:model="levelName" maxlength="60" class="{{ $inputClass }} sm:max-w-xs font-bold">
                <button type="button" wire:click="renameLevel" class="px-3.5 py-2.5 rounded-xl text-xs font-bold text-slate-700 bg-slate-100 hover:bg-slate-200 transition">{{ __('messages.agency_prices_rename') }}</button>
                <button type="button" x-data
                    @click="Swal.fire({ icon: 'warning', title: @js(__('messages.agency_prices_delete_level') . ': ' . $level->name), text: @js(__('messages.agency_prices_delete_level_confirm')), showCancelButton: true, confirmButtonText: @js(__('messages.agency_prices_delete_level')), cancelButtonText: @js(__('messages.cancel')), confirmButtonColor: '#e11d48' }).then(r => { if (r.isConfirmed) $wire.deleteLevel() })"
                    class="px-3.5 py-2.5 rounded-xl text-xs font-bold text-rose-700 bg-rose-50 hover:bg-rose-100 transition">🗑️ {{ __('messages.agency_prices_delete_level') }}</button>
            </div>
            @error('levelName') <p class="text-rose-600 text-xs font-bold">{{ $message }}</p> @enderror

            <div>
                <div class="text-xs font-black text-slate-600">{{ __('messages.agency_prices_level_users') }}</div>
                <div class="text-[11px] text-slate-400 mb-2">{{ __('messages.agency_prices_level_users_hint') }}</div>
                <div class="flex flex-wrap gap-2">
                    @forelse($members as $member)
                        @php $inLevel = (int) $member->agency_price_level_id === $level->id; @endphp
                        <button type="button" wire:click="toggleMember({{ $member->id }})" wire:key="level-member-{{ $member->id }}"
                            class="rounded-full px-3 py-1.5 text-xs font-bold border transition {{ $inLevel ? 'bg-primary-600 border-primary-600 text-white' : 'bg-white border-slate-200 text-slate-600 hover:border-slate-300' }}">
                            {{ $inLevel ? '✓ ' : '' }}{{ $member->name }}
                        </button>
                    @empty
                        <span class="text-xs text-slate-400 font-bold">{{ __('messages.agency_no_users') }}</span>
                    @endforelse
                </div>
            </div>
        @endif
    </div>

    {{-- Quick fill: every package's box at once, from what the agent pays us plus his profit --}}
    <div class="rounded-2xl border border-slate-100 bg-slate-50/60 p-3 sm:p-4 space-y-2">
        <div class="text-xs font-black text-slate-700">⚡ {{ __('messages.agency_prices_quick_fill_title') }}</div>
        <form wire:submit="fillFromCost" class="flex flex-wrap items-center gap-2">
            <span class="text-xs font-bold text-slate-600">{{ $say('agency_prices_quick_fill') }}</span>
            <input type="number" step="0.01" min="0" wire:model="fillAmount" class="{{ $fieldClass }} w-24" dir="ltr">
            <select wire:model="fillMode" class="{{ $fieldClass }} w-20 font-bold" dir="ltr">
                <option value="amount">₺</option>
                <option value="percent">%</option>
            </select>
            <button type="submit" class="px-3.5 py-2.5 rounded-xl text-xs font-black text-white bg-slate-800 hover:bg-slate-900 transition">{{ __('messages.agency_prices_fill') }}</button>
            <button type="button" wire:click="clearPrices" class="px-3.5 py-2.5 rounded-xl text-xs font-bold text-slate-600 bg-white border border-slate-200 hover:bg-slate-100 transition">{{ __('messages.agency_prices_clear') }}</button>
        </form>
        @error('fillAmount') <p class="text-rose-600 text-xs font-bold">{{ $message }}</p> @enderror
        <p class="text-[11px] text-slate-500 leading-relaxed">💡 {{ $say('agency_prices_quick_fill_example') }}</p>
    </div>

    @if (session()->has('agency_prices_info'))
        <div class="p-3 bg-sky-50 text-sky-800 rounded-xl border border-sky-100 text-sm font-bold">{{ session('agency_prices_info') }}</div>
    @endif
    @if (session()->has('agency_prices_success'))
        <div class="p-3 bg-green-50 text-green-700 rounded-xl border border-green-100 text-sm font-bold">{{ session('agency_prices_success') }}</div>
    @endif

    {{-- The prices, by category of packages --}}
    @forelse($groups as $tab => $packages)
        <div wire:key="group-{{ $tab }}" class="rounded-2xl border border-slate-100 overflow-hidden">
            <div class="bg-slate-50 px-4 py-2.5 text-sm font-black text-slate-700">{{ SimPackage::tabFlag($tab) }} {{ __('messages.sim_tab_' . $tab) }}</div>
            <div class="hidden sm:grid grid-cols-[1fr_90px_90px_130px_100px] gap-3 px-4 pt-3 pb-1 text-[11px] font-black text-slate-400 leading-tight">
                <span>{{ __('messages.agency_prices_col_package') }}</span>
                <span>{{ $say('agency_prices_col_ours') }}</span>
                <span>{{ $say('agency_prices_col_cost') }}</span>
                <span>{{ $say('agency_prices_col_yours') }}</span>
                <span>{{ $say('agency_prices_col_profit') }}</span>
            </div>
            <div class="divide-y divide-slate-50">
                @foreach($packages as $package)
                    @php $row = $rows[$package->id]; @endphp
                    <div wire:key="price-{{ $level->id }}-{{ $package->id }}-{{ $version }}"
                        x-data="{ v: @js($prices[(string) $package->id] ?? ''), cost: {{ $row['cost'] }}, fallback: {{ $row['fallback'] }},
                            get price() { const n = parseFloat(String(this.v).replace(',', '.')); return isNaN(n) || n <= 0 ? this.fallback : n },
                            get profit() { return Math.round((this.price - this.cost) * 100) / 100 } }"
                        class="grid grid-cols-3 sm:grid-cols-[1fr_90px_90px_130px_100px] gap-x-3 gap-y-1.5 items-center px-4 py-3">
                        <div class="col-span-3 sm:col-span-1 font-bold text-slate-800 text-sm">{{ $package->localized_name }}</div>
                        <div class="text-xs text-slate-500"><span class="sm:hidden text-[10px] text-slate-400">{{ $say('agency_prices_col_ours') }}: </span><span dir="ltr">{{ $fmt($row['ours']) }} ₺</span></div>
                        <div class="text-xs font-black text-slate-700"><span class="sm:hidden text-[10px] font-bold text-slate-400">{{ $say('agency_prices_col_cost') }}: </span><span dir="ltr">{{ $fmt($row['cost']) }} ₺</span></div>
                        <div class="sm:hidden"></div>
                        <div class="col-span-2 sm:col-span-1">
                            <input type="text" inputmode="decimal" wire:model="prices.{{ $package->id }}" x-on:input="v = $event.target.value"
                                placeholder="{{ $fmt($row['fallback']) }}" dir="ltr"
                                class="{{ $inputClass }} font-black @error('prices.' . $package->id) border-rose-400 @enderror">
                            @error('prices.' . $package->id) <p class="text-rose-600 text-[10px] font-bold mt-1">{{ $message }}</p> @enderror
                        </div>
                        <div class="text-xs font-black" dir="ltr" :class="profit > 0 ? 'text-emerald-600' : (profit < 0 ? 'text-rose-600' : 'text-slate-400')">
                            <span x-text="(profit > 0 ? '+' : '') + profit.toFixed(2).replace(/\.00$/, '') + ' ₺'"></span>
                            <div x-show="profit < 0" x-cloak class="text-[10px] font-bold text-rose-500 leading-tight" dir="auto">{{ $say('agency_prices_below_cost') }}</div>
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
                class="px-6 py-3 rounded-2xl text-sm font-black text-white bg-primary-600 hover:bg-primary-700 shadow-lg transition disabled:opacity-60">
                💾 {{ $say('agency_prices_save') }}
            </button>
        </div>
    @endif
</div>
