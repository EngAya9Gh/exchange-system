<div class="space-y-6">
    <div class="bg-white rounded-[24px] shadow-soft border border-slate-50 p-5 sm:p-8">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 mb-6">
            <div>
                <h3 class="text-xl font-black text-slate-800">🏷️ {{ __('messages.agencies_title') }}</h3>
                <p class="text-xs text-slate-500 mt-1 leading-relaxed max-w-2xl">{{ __('messages.agencies_desc') }}</p>
            </div>
            <button type="button" wire:click="create"
                class="inline-flex items-center justify-center gap-2 px-5 py-2.5 rounded-xl text-sm font-black text-white bg-primary-600 hover:bg-primary-700 shadow-sm transition">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 6v12m6-6H6"></path></svg>
                {{ __('messages.agency_add') }}
            </button>
        </div>

        @if (session()->has('agency_success'))
            <div class="mb-5 p-3 bg-green-50 text-green-700 rounded-xl border border-green-100 text-sm font-bold">{{ session('agency_success') }}</div>
        @endif

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
            @forelse($agencies as $agency)
                <div wire:key="agency-{{ $agency->id }}" class="rounded-2xl border-2 p-4 {{ $agency->is_active ? 'border-slate-100' : 'border-slate-100 opacity-60' }}">
                    <div class="flex items-start justify-between gap-3">
                        <div class="flex items-center gap-3 min-w-0">
                            <div class="shrink-0 w-14 h-14 rounded-2xl bg-slate-50 border border-slate-100 flex items-center justify-center overflow-hidden">
                                @if($agency->logoUrl())
                                    <img src="{{ $agency->logoUrl() }}" alt="" class="max-w-full max-h-full object-contain">
                                @else
                                    <span class="text-xl font-black text-primary-600">{{ mb_substr($agency->name, 0, 1) }}</span>
                                @endif
                            </div>
                            <div class="min-w-0">
                                <div class="font-black text-slate-800 truncate">{{ $agency->name }}</div>
                                <div class="text-xs font-bold text-emerald-700 mt-0.5" dir="ltr">+{{ $agency->whatsapp }}</div>
                                <div class="text-[11px] font-bold text-slate-400 mt-0.5">{{ __('messages.agency_users_count', ['count' => $agency->users_count]) }} · <span dir="ltr">{{ number_format((float) $agency->users_sum_balance, 2) }} ₺</span></div>
                                <div class="text-[11px] font-bold mt-0.5 {{ $agency->owner ? 'text-fuchsia-700' : 'text-amber-700' }}">
                                    {{ $agency->owner ? '👑 ' . __('messages.agency_owner_is', ['name' => $agency->owner->name, 'username' => $agency->owner->username]) : '⚠️ ' . __('messages.agency_no_owner') }}
                                </div>
                                {{-- What the agent pays us: the general wholesale price, or his own on some packages --}}
                                <div class="text-[11px] font-bold mt-0.5 text-teal-700">
                                    🏷️ {{ $agency->wholesale_prices_count
                                        ? __('messages.agency_wholesale_special_count', ['count' => $agency->wholesale_prices_count])
                                        : ($agency->owner && !$agency->owner->is_wholesale ? __('messages.agency_wholesale_summary_normal') : __('messages.agency_wholesale_summary_general')) }}
                                </div>
                            </div>
                        </div>
                        <button type="button" wire:click="toggleActive({{ $agency->id }})" role="switch" aria-checked="{{ $agency->is_active ? 'true' : 'false' }}"
                            class="inline-flex items-center gap-2 text-xs font-bold shrink-0">
                            <span class="relative inline-flex h-5 w-9 rounded-full transition-colors {{ $agency->is_active ? 'bg-emerald-500' : 'bg-slate-300' }}">
                                <span class="absolute top-0.5 h-4 w-4 rounded-full bg-white shadow transition-all {{ $agency->is_active ? 'start-[18px]' : 'start-0.5' }}"></span>
                            </span>
                            <span class="{{ $agency->is_active ? 'text-emerald-700' : 'text-slate-500' }}">{{ $agency->is_active ? __('messages.agency_active') : __('messages.agency_stopped') }}</span>
                        </button>
                    </div>

                    {{-- The link the agency gives to its users --}}
                    <div class="mt-3 flex items-center gap-2 rounded-xl bg-slate-50 border border-slate-100 px-3 py-2" x-data="{ copied: false }">
                        <span class="flex-1 min-w-0 truncate text-xs font-mono text-slate-600" dir="ltr">{{ $agency->link() }}</span>
                        <button type="button" @click="navigator.clipboard.writeText(@js($agency->link())); copied = true; setTimeout(() => copied = false, 2000)"
                            class="shrink-0 text-[11px] font-black px-2.5 py-1 rounded-lg bg-white border border-slate-200 text-slate-600 hover:text-primary-600 transition">
                            <span x-show="!copied">{{ __('messages.agency_copy_link') }}</span>
                            <span x-show="copied" x-cloak class="text-emerald-600">✓</span>
                        </button>
                    </div>

                    <div class="mt-3 flex justify-end gap-2">
                        <button type="button" wire:click="openWholesale({{ $agency->id }})" class="text-xs font-bold px-3 py-1.5 rounded-lg bg-teal-50 text-teal-700 hover:bg-teal-100 transition">🏷️ {{ __('messages.agency_wholesale_btn') }}</button>
                        <button type="button" wire:click="openPrices({{ $agency->id }})" class="text-xs font-bold px-3 py-1.5 rounded-lg bg-primary-50 text-primary-700 hover:bg-primary-100 transition">💲 {{ __('messages.agencies_prices') }}</button>
                        <button type="button" wire:click="edit({{ $agency->id }})" class="text-xs font-bold px-3 py-1.5 rounded-lg bg-slate-100 text-slate-700 hover:bg-slate-200 transition">{{ __('messages.sim_edit') }}</button>
                    </div>
                </div>
            @empty
                <div class="lg:col-span-2 text-center text-slate-400 py-10 font-bold">{{ __('messages.agencies_empty') }}</div>
            @endforelse
        </div>

        <p class="mt-5 text-[11px] text-slate-400 leading-relaxed">{{ __('messages.agencies_users_hint') }}</p>
    </div>

    @if($showForm)
        <div class="fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-sm flex items-end sm:items-center justify-center sm:p-4" wire:key="agency-form">
            <form wire:submit="save" class="bg-white w-full sm:max-w-md rounded-t-3xl sm:rounded-3xl shadow-xl flex flex-col max-h-[100dvh] sm:max-h-[calc(100dvh-2rem)]" @keydown.escape.window="$wire.cancel()">
                <div class="shrink-0 px-6 pt-6 pb-4 border-b border-slate-100">
                    <h3 class="text-lg font-black text-slate-800">{{ $editingId ? __('messages.agency_edit') : __('messages.agency_add') }}</h3>
                </div>
                <div class="flex-1 min-h-0 overflow-y-auto px-6 py-5 space-y-4">
                    <div>
                        <label class="block text-xs font-bold text-gray-700 mb-1.5">{{ __('messages.agency_name') }}</label>
                        <input type="text" wire:model="name" maxlength="100" class="block w-full rounded-xl border-gray-300 focus:border-primary-500 focus:ring-primary-500 shadow-sm text-sm font-bold">
                        <p class="text-[11px] text-slate-400 mt-1">{{ __('messages.agency_name_hint') }}</p>
                        @error('name') <span class="text-rose-500 text-xs font-bold">{{ $message }}</span> @enderror
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-700 mb-1.5">{{ __('messages.agency_whatsapp') }}</label>
                        <input type="tel" dir="ltr" wire:model="whatsapp" maxlength="20" placeholder="905XXXXXXXXX" class="block w-full rounded-xl border-gray-300 focus:border-primary-500 focus:ring-primary-500 shadow-sm text-sm font-bold">
                        <p class="text-[11px] text-slate-400 mt-1">{{ __('messages.agency_whatsapp_hint') }}</p>
                        @error('whatsapp') <span class="text-rose-500 text-xs font-bold">{{ $message }}</span> @enderror
                    </div>
                    {{-- The agency owner: a new account opened here, or an existing customer --}}
                    @php $field = 'block w-full rounded-xl border-gray-300 focus:border-primary-500 focus:ring-primary-500 shadow-sm text-sm'; @endphp
                    <div class="rounded-2xl border border-fuchsia-100 bg-fuchsia-50/40 p-3 space-y-3">
                        <div class="text-xs font-black text-fuchsia-800">👑 {{ __('messages.agency_owner_title') }}</div>
                        <div class="grid grid-cols-2 gap-2">
                            @foreach(['new' => __('messages.agency_owner_mode_new'), 'existing' => __('messages.agency_owner_mode_existing')] as $mode => $label)
                                <button type="button" wire:click="$set('ownerMode', '{{ $mode }}')" wire:key="owner-mode-{{ $mode }}"
                                    class="rounded-xl border-2 px-2 py-2 text-xs font-black transition {{ $ownerMode === $mode ? 'border-fuchsia-500 bg-white text-fuchsia-700' : 'border-transparent bg-white/60 text-slate-500 hover:bg-white' }}">{{ $label }}</button>
                            @endforeach
                        </div>

                        @if($ownerMode === 'new')
                            <div>
                                <label class="block text-[11px] font-bold text-gray-700 mb-1">{{ __('messages.agency_user_name') }}</label>
                                <input type="text" wire:model="newOwnerName" maxlength="255" class="{{ $field }} font-bold">
                                @error('newOwnerName') <span class="text-rose-500 text-xs font-bold">{{ $message }}</span> @enderror
                            </div>
                            <div>
                                <label class="block text-[11px] font-bold text-gray-700 mb-1">{{ __('messages.agency_user_username') }}</label>
                                <input type="text" dir="ltr" wire:model="newOwnerUsername" maxlength="255" autocomplete="off" class="{{ $field }} font-mono">
                                <p class="text-[11px] text-slate-400 mt-1">{{ __('messages.agency_username_hint') }}</p>
                                @error('newOwnerUsername') <span class="text-rose-500 text-xs font-bold">{{ $message }}</span> @enderror
                            </div>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-[11px] font-bold text-gray-700 mb-1">{{ __('messages.agency_user_phone') }}</label>
                                    <input type="tel" dir="ltr" wire:model="newOwnerPhone" maxlength="20" placeholder="905XXXXXXXXX" class="{{ $field }}">
                                    @error('newOwnerPhone') <span class="text-rose-500 text-xs font-bold">{{ $message }}</span> @enderror
                                </div>
                                <div>
                                    <label class="block text-[11px] font-bold text-gray-700 mb-1">{{ __('messages.agency_user_password') }}</label>
                                    <input type="text" dir="ltr" wire:model="newOwnerPassword" autocomplete="new-password" class="{{ $field }} font-mono">
                                    @error('newOwnerPassword') <span class="text-rose-500 text-xs font-bold">{{ $message }}</span> @enderror
                                </div>
                            </div>
                            <label class="flex items-center gap-2.5 cursor-pointer select-none">
                                <input type="checkbox" wire:model="newOwnerWholesale" class="rounded border-gray-300 text-primary-600 focus:ring-primary-500 w-4 h-4">
                                <span class="text-xs font-bold text-slate-700">🏷️ {{ __('messages.agency_owner_wholesale') }}</span>
                            </label>
                            <p class="text-[11px] text-slate-500 leading-relaxed">{{ __('messages.agency_owner_new_hint') }}</p>
                        @else
                            {{-- An existing account: searchable list by name, username or phone --}}
                            @if($selectedOwner)
                                <div class="flex items-center gap-3 rounded-xl bg-white border-2 border-fuchsia-300 px-3 py-2.5">
                                    <span class="shrink-0 w-9 h-9 rounded-full bg-fuchsia-100 text-fuchsia-700 font-black flex items-center justify-center">{{ mb_substr($selectedOwner->name, 0, 1) }}</span>
                                    <div class="flex-1 min-w-0">
                                        <div class="text-sm font-black text-slate-800 truncate">👑 {{ $selectedOwner->name }}</div>
                                        <div class="text-[11px] text-slate-500 flex flex-wrap gap-x-2">
                                            <span dir="ltr">@ {{ $selectedOwner->username }}</span>
                                            @if($selectedOwner->phone)<span dir="ltr">📱 {{ $selectedOwner->phone }}</span>@endif
                                        </div>
                                    </div>
                                    <button type="button" wire:click="clearOwner" class="shrink-0 text-[11px] font-bold text-slate-600 bg-slate-100 hover:bg-slate-200 rounded-lg px-2.5 py-1.5 transition">{{ __('messages.agency_owner_change') }}</button>
                                </div>
                                <p class="text-[11px] text-slate-400">{{ __('messages.agency_owner_hint') }}</p>
                            @else
                                <div class="relative">
                                    <span class="pointer-events-none absolute inset-y-0 start-3 flex items-center text-slate-400">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.35-4.35M17 11a6 6 0 11-12 0 6 6 0 0112 0z"></path></svg>
                                    </span>
                                    <input type="search" wire:model.live.debounce.300ms="ownerSearch" autocomplete="off" placeholder="{{ __('messages.agency_owner_search') }}" class="{{ $field }} ps-9">
                                </div>
                                @if(trim($ownerSearch) !== '')
                                    <div class="rounded-xl border border-slate-200 bg-white divide-y divide-slate-100 max-h-64 overflow-y-auto shadow-sm">
                                        @forelse($ownerResults as [$candidate, $problem])
                                            <button type="button" wire:key="owner-option-{{ $candidate->id }}"
                                                @if($problem) disabled @else wire:click="selectOwner({{ $candidate->id }})" @endif
                                                class="w-full text-start flex items-center gap-3 px-3 py-2.5 transition {{ $problem ? 'opacity-60 cursor-not-allowed' : 'hover:bg-fuchsia-50' }}">
                                                <span class="shrink-0 w-8 h-8 rounded-full bg-slate-100 text-slate-600 text-sm font-black flex items-center justify-center">{{ mb_substr($candidate->name, 0, 1) }}</span>
                                                <span class="flex-1 min-w-0">
                                                    <span class="block text-sm font-black text-slate-800 truncate">{{ $candidate->name }}</span>
                                                    <span class="block text-[11px] text-slate-500 truncate">
                                                        <span dir="ltr">@ {{ $candidate->username }}</span>
                                                        @if($candidate->phone) · <span dir="ltr">{{ $candidate->phone }}</span>@endif
                                                    </span>
                                                    @if($problem)
                                                        <span class="block text-[11px] font-bold text-amber-700">{{ __($problem) }}</span>
                                                    @endif
                                                </span>
                                                <span class="shrink-0 text-[11px] font-bold text-slate-400" dir="ltr">{{ number_format((float) $candidate->balance, 2) }} ₺</span>
                                            </button>
                                        @empty
                                            <div class="px-3 py-4 text-center text-xs font-bold text-slate-400">{{ __('messages.agency_owner_no_match') }}</div>
                                        @endforelse
                                    </div>
                                @else
                                    <p class="text-[11px] text-slate-400">{{ __('messages.agency_owner_search_hint') }}</p>
                                @endif
                            @endif
                            @error('ownerUsername') <span class="text-rose-500 text-xs font-bold">{{ $message }}</span> @enderror
                        @endif
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-700 mb-1.5">{{ __('messages.agency_slug') }}</label>
                        <div class="flex rounded-xl shadow-sm" dir="ltr">
                            <span class="inline-flex items-center px-3 rounded-l-xl border border-r-0 border-gray-300 bg-slate-100 text-slate-500 text-xs font-mono">/a/</span>
                            <input type="text" wire:model="slug" maxlength="60" placeholder="mohammed" class="block w-full min-w-0 rounded-none rounded-r-xl border-gray-300 focus:border-primary-500 focus:ring-primary-500 text-sm font-mono">
                        </div>
                        <p class="text-[11px] text-slate-400 mt-1">{{ __('messages.agency_slug_hint') }}</p>
                        @error('slug') <span class="text-rose-500 text-xs font-bold">{{ $message }}</span> @enderror
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-700 mb-1.5">{{ __('messages.agency_logo') }}</label>
                        <div class="flex items-center gap-3">
                            @if($logo)
                                <img src="{{ $logo->temporaryUrl() }}" alt="" class="h-12 max-w-[120px] object-contain rounded-lg border border-slate-100">
                            @elseif($currentLogo)
                                <img src="{{ $currentLogo }}" alt="" class="h-12 max-w-[120px] object-contain rounded-lg border border-slate-100">
                                <button type="button" wire:click="removeLogo" class="text-[11px] font-bold text-rose-600 hover:underline">{{ __('messages.agency_logo_remove') }}</button>
                            @endif
                            <input type="file" wire:model="logo" accept="image/*" class="block w-full text-xs text-slate-500 file:me-3 file:rounded-lg file:border-0 file:bg-slate-100 file:px-3 file:py-2 file:text-xs file:font-bold file:text-slate-700">
                        </div>
                        <p class="text-[11px] text-slate-400 mt-1">{{ __('messages.agency_logo_hint') }}</p>
                        @error('logo') <span class="text-rose-500 text-xs font-bold">{{ $message }}</span> @enderror
                    </div>
                    <label class="flex items-start gap-3 cursor-pointer select-none rounded-xl border border-slate-200 px-3 py-2.5">
                        <input type="checkbox" wire:model="isActive" class="mt-0.5 rounded border-gray-300 text-primary-600 focus:ring-primary-500 w-5 h-5">
                        <span>
                            <span class="block text-sm font-bold text-slate-700">{{ __('messages.agency_active') }}</span>
                            <span class="block text-[11px] text-slate-400 mt-0.5 leading-relaxed">{{ __('messages.agency_active_hint') }}</span>
                        </span>
                    </label>
                </div>
                <div class="shrink-0 flex flex-row-reverse sm:flex-row sm:justify-end gap-3 px-6 py-4 border-t border-slate-100 bg-slate-50/70 sm:rounded-b-3xl">
                    <button type="button" wire:click="cancel" class="flex-1 sm:flex-none px-6 py-2.5 rounded-xl text-sm font-bold text-slate-600 bg-white border border-slate-200 hover:bg-slate-100 transition">{{ __('messages.sim_cancel') }}</button>
                    <button type="submit" wire:loading.attr="disabled" wire:target="save,logo" class="flex-[2] sm:flex-none px-8 py-2.5 rounded-xl text-sm font-black text-white bg-primary-600 hover:bg-primary-700 shadow-sm transition disabled:opacity-60">{{ __('messages.sim_save') }}</button>
                </div>
            </form>
        </div>
    @endif
    {{-- An agency's prices, set here for an agent who cannot set them himself --}}
    @if($pricesAgency)
        <div class="fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-sm flex items-end sm:items-center justify-center sm:p-4" wire:key="agency-prices-modal" @keydown.escape.window="$wire.closePrices()">
            <div class="bg-white w-full sm:max-w-4xl rounded-t-3xl sm:rounded-3xl shadow-xl flex flex-col max-h-[100dvh] sm:max-h-[calc(100dvh-2rem)]">
                <div class="shrink-0 px-6 pt-6 pb-4 border-b border-slate-100 flex items-center justify-between gap-3">
                    <h3 class="text-lg font-black text-slate-800">💲 {{ __('messages.agency_prices_admin_title', ['name' => $pricesAgency->name]) }}</h3>
                    <button type="button" wire:click="closePrices" class="shrink-0 w-9 h-9 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-600 font-black">✕</button>
                </div>
                <div class="flex-1 min-h-0 overflow-y-auto px-6 py-5">
                    <livewire:agency.price-list :agency-id="$pricesAgency->id" :key="'admin-prices-' . $pricesAgency->id" />
                </div>
            </div>
        </div>
    @endif
    {{-- What one agent pays us: the general wholesale price, or his own on some packages --}}
    @if($wholesaleAgency)
        <div class="fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-sm flex items-end sm:items-center justify-center sm:p-4" wire:key="agent-wholesale-modal" @keydown.escape.window="$wire.closeWholesale()">
            <div class="bg-white w-full sm:max-w-4xl rounded-t-3xl sm:rounded-3xl shadow-xl flex flex-col max-h-[100dvh] sm:max-h-[calc(100dvh-2rem)]">
                <div class="shrink-0 px-6 pt-6 pb-4 border-b border-slate-100 flex items-center justify-between gap-3">
                    <h3 class="text-lg font-black text-slate-800">🏷️ {{ __('messages.agency_wholesale_title', ['name' => $wholesaleAgency->name]) }}</h3>
                    <button type="button" wire:click="closeWholesale" class="shrink-0 w-9 h-9 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-600 font-black">✕</button>
                </div>
                <div class="flex-1 min-h-0 overflow-y-auto px-6 py-5">
                    <livewire:admin.agent-wholesale-prices :agency-id="$wholesaleAgency->id" :key="'agent-wholesale-' . $wholesaleAgency->id" />
                </div>
            </div>
        </div>
    @endif
</div>
