@php
    $money = fn ($amount) => number_format((float) $amount, 2);
    $inputClass = 'block w-full rounded-xl border-gray-300 focus:border-primary-500 focus:ring-primary-500 shadow-sm text-sm';
@endphp

<div class="py-6 sm:py-10" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
    <div class="max-w-6xl mx-auto px-4 sm:px-6 space-y-6">

        {{-- Header: the agency's own brand --}}
        <div class="bg-white rounded-[24px] shadow-soft border border-slate-50 p-5 sm:p-7 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div class="flex items-center gap-4 min-w-0">
                <x-brand-logo :agency="$agency" class="h-12" />
                <div class="min-w-0">
                    <h1 class="text-xl sm:text-2xl font-black text-slate-800">👥 {{ __('messages.agency_my_users') }}</h1>
                    <p class="text-xs text-slate-500 mt-1 leading-relaxed">{{ __('messages.agency_my_users_desc') }}</p>
                </div>
            </div>
            <div class="flex flex-wrap gap-2 shrink-0">
                <a href="{{ route('apps') }}" class="px-4 py-2.5 rounded-xl text-sm font-bold text-slate-600 bg-slate-100 hover:bg-slate-200 transition">{{ __('messages.change_system') }}</a>
                <button type="button" wire:click="create" class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl text-sm font-black text-white bg-primary-600 hover:bg-primary-700 shadow-sm transition">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 6v12m6-6H6"></path></svg>
                    {{ __('messages.agency_add_user') }}
                </button>
            </div>
        </div>

        {{-- Figures --}}
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <div class="bg-white rounded-2xl border border-slate-100 p-5">
                <div class="text-xs font-bold text-slate-500">{{ __('messages.agency_my_balance') }}</div>
                <div class="text-2xl font-black text-primary-600 mt-1" dir="ltr">{{ $money($owner->balance) }} ₺</div>
                @if((float) $owner->balance_limit > 0 && !$owner->has_unlimited_balance)
                    <div class="text-[11px] font-bold text-slate-400 mt-0.5">{{ __('messages.agency_credit_limit', ['amount' => $money($owner->balance_limit)]) }}</div>
                @endif
            </div>
            <div class="bg-white rounded-2xl border border-slate-100 p-5">
                <div class="text-xs font-bold text-slate-500">{{ __('messages.agency_users_total') }}</div>
                <div class="text-2xl font-black text-slate-800 mt-1">{{ $membersCount }}</div>
            </div>
            <div class="bg-white rounded-2xl border border-slate-100 p-5">
                <div class="text-xs font-bold text-slate-500">{{ __('messages.agency_users_balance') }}</div>
                <div class="text-2xl font-black text-slate-800 mt-1" dir="ltr">{{ $money($membersBalance) }} ₺</div>
            </div>
        </div>

        @if (session()->has('agency_users_success'))
            <div class="p-4 bg-green-50 text-green-700 rounded-xl border border-green-100 text-sm font-bold">{{ session('agency_users_success') }}</div>
        @endif

        {{-- Users --}}
        <div class="bg-white rounded-[24px] shadow-soft border border-slate-50 p-5 sm:p-7">
            <input type="search" wire:model.live.debounce.400ms="search" placeholder="{{ __('messages.agency_search_users') }}" class="{{ $inputClass }} mb-5">

            <div class="space-y-3">
                @forelse($members as $member)
                    <div wire:key="member-{{ $member->id }}" class="rounded-2xl border-2 p-4 flex flex-col lg:flex-row lg:items-center gap-4 {{ $member->is_active ? 'border-slate-100' : 'border-slate-100 bg-slate-50/60' }}">
                        <div class="flex-1 min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-black text-slate-800">{{ $member->name }}</span>
                                @if($member->api_enabled && $member->hasApiToken())
                                    <span class="rounded-full bg-slate-800 text-white px-2 py-0.5 text-[10px] font-black">🔌 API</span>
                                @endif
                            </div>
                            <div class="text-xs text-slate-500 mt-1 flex flex-wrap gap-x-3 gap-y-1">
                                <span dir="ltr">@ {{ $member->username }}</span>
                                @if($member->phone)<span dir="ltr">📱 {{ $member->phone }}</span>@endif
                            </div>
                        </div>

                        <div class="shrink-0 text-start lg:text-end">
                            <div class="text-[11px] font-bold text-slate-400">{{ __('messages.agency_user_balance') }}</div>
                            <div class="text-lg font-black {{ (float) $member->balance < 0 ? 'text-rose-600' : 'text-slate-800' }}" dir="ltr">{{ $money($member->balance) }} ₺</div>
                        </div>

                        <div class="shrink-0 flex flex-wrap items-center gap-2">
                            <button type="button" wire:click="openBalance({{ $member->id }}, 'in')" class="px-3 py-2 rounded-xl text-xs font-black text-white bg-emerald-600 hover:bg-emerald-700 transition">＋ {{ __('messages.agency_top_up') }}</button>
                            <button type="button" wire:click="openBalance({{ $member->id }}, 'out')" class="px-3 py-2 rounded-xl text-xs font-black text-emerald-800 bg-emerald-50 hover:bg-emerald-100 transition">－ {{ __('messages.agency_take_back') }}</button>
                            <button type="button" wire:click="openStatement({{ $member->id }})" class="px-3 py-2 rounded-xl text-xs font-bold text-slate-700 bg-slate-100 hover:bg-slate-200 transition">{{ __('messages.agency_statement') }}</button>
                            <button type="button" wire:click="openApi({{ $member->id }})" class="px-3 py-2 rounded-xl text-xs font-bold text-slate-700 bg-slate-100 hover:bg-slate-200 transition">🔌 API</button>
                            <button type="button" wire:click="edit({{ $member->id }})" class="px-3 py-2 rounded-xl text-xs font-bold text-slate-700 bg-slate-100 hover:bg-slate-200 transition">{{ __('messages.sim_edit') }}</button>
                            <button type="button" wire:click="toggleActive({{ $member->id }})" role="switch" aria-checked="{{ $member->is_active ? 'true' : 'false' }}" class="inline-flex items-center gap-2 px-1 text-xs font-bold">
                                <span class="relative inline-flex h-5 w-9 rounded-full transition-colors {{ $member->is_active ? 'bg-emerald-500' : 'bg-slate-300' }}">
                                    <span class="absolute top-0.5 h-4 w-4 rounded-full bg-white shadow transition-all {{ $member->is_active ? 'start-[18px]' : 'start-0.5' }}"></span>
                                </span>
                                <span class="{{ $member->is_active ? 'text-emerald-700' : 'text-slate-500' }}">{{ $member->is_active ? __('messages.agency_user_enabled') : __('messages.agency_user_disabled') }}</span>
                            </button>
                        </div>
                    </div>
                @empty
                    <div class="text-center text-slate-400 py-10 font-bold">{{ $search !== '' ? __('messages.agency_no_match') : __('messages.agency_no_users') }}</div>
                @endforelse
            </div>
        </div>
    </div>

    {{-- Add / edit an account --}}
    @if($showForm)
        <div class="fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-sm flex items-end sm:items-center justify-center sm:p-4" wire:key="member-form">
            <form wire:submit="save" class="bg-white w-full sm:max-w-md rounded-t-3xl sm:rounded-3xl shadow-xl flex flex-col max-h-[100dvh] sm:max-h-[calc(100dvh-2rem)]" @keydown.escape.window="$wire.cancel()">
                <div class="shrink-0 px-6 pt-6 pb-4 border-b border-slate-100">
                    <h3 class="text-lg font-black text-slate-800">{{ $editingId ? __('messages.agency_edit_user') : __('messages.agency_add_user') }}</h3>
                </div>
                <div class="flex-1 min-h-0 overflow-y-auto px-6 py-5 space-y-4">
                    <div>
                        <label class="block text-xs font-bold text-gray-700 mb-1.5">{{ __('messages.agency_user_name') }}</label>
                        <input type="text" wire:model="name" maxlength="255" class="{{ $inputClass }} font-bold">
                        @error('name') <span class="text-rose-500 text-xs font-bold">{{ $message }}</span> @enderror
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-700 mb-1.5">{{ __('messages.agency_user_username') }}</label>
                        <input type="text" dir="ltr" wire:model="username" maxlength="255" autocomplete="off" class="{{ $inputClass }} font-mono">
                        <p class="text-[11px] text-slate-400 mt-1">{{ __('messages.agency_username_hint') }}</p>
                        @error('username') <span class="text-rose-500 text-xs font-bold">{{ $message }}</span> @enderror
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-700 mb-1.5">{{ __('messages.agency_user_phone') }}</label>
                        <input type="tel" dir="ltr" wire:model="phone" maxlength="20" placeholder="905XXXXXXXXX" class="{{ $inputClass }}">
                        @error('phone') <span class="text-rose-500 text-xs font-bold">{{ $message }}</span> @enderror
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-700 mb-1.5">{{ __('messages.agency_user_password') }}</label>
                        <input type="text" dir="ltr" wire:model="password" autocomplete="new-password" placeholder="{{ $editingId ? __('messages.agency_password_keep') : '' }}" class="{{ $inputClass }} font-mono">
                        <p class="text-[11px] text-slate-400 mt-1">{{ __('messages.agency_password_hint') }}</p>
                        @error('password') <span class="text-rose-500 text-xs font-bold">{{ $message }}</span> @enderror
                    </div>
                    <label class="flex items-center gap-3 cursor-pointer select-none rounded-xl border border-slate-200 px-3 py-2.5">
                        <input type="checkbox" wire:model="isActive" class="rounded border-gray-300 text-primary-600 focus:ring-primary-500 w-5 h-5">
                        <span class="text-sm font-bold text-slate-700">{{ __('messages.agency_user_enabled') }}</span>
                    </label>
                </div>
                <div class="shrink-0 flex flex-row-reverse sm:flex-row sm:justify-end gap-3 px-6 py-4 border-t border-slate-100 bg-slate-50/70 sm:rounded-b-3xl">
                    <button type="button" wire:click="cancel" class="flex-1 sm:flex-none px-6 py-2.5 rounded-xl text-sm font-bold text-slate-600 bg-white border border-slate-200 hover:bg-slate-100 transition">{{ __('messages.sim_cancel') }}</button>
                    <button type="submit" wire:loading.attr="disabled" wire:target="save" class="flex-[2] sm:flex-none px-8 py-2.5 rounded-xl text-sm font-black text-white bg-primary-600 hover:bg-primary-700 shadow-sm transition disabled:opacity-60">{{ __('messages.sim_save') }}</button>
                </div>
            </form>
        </div>
    @endif

    {{-- Top up / take back --}}
    @if($balanceMember)
        @php $isTopUp = $balanceDirection === \App\Services\AgencyBalanceService::TOP_UP; @endphp
        <div class="fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-sm flex items-end sm:items-center justify-center sm:p-4" wire:key="member-balance">
            <form wire:submit="saveBalance" class="bg-white w-full sm:max-w-md rounded-t-3xl sm:rounded-3xl shadow-xl" @keydown.escape.window="$wire.closeModals()">
                <div class="px-6 pt-6 pb-4 border-b border-slate-100">
                    <h3 class="text-lg font-black text-slate-800">{{ $isTopUp ? __('messages.agency_top_up') : __('messages.agency_take_back') }} · {{ $balanceMember->name }}</h3>
                    <p class="text-xs text-slate-500 mt-1">{{ $isTopUp ? __('messages.agency_top_up_hint', ['balance' => $money($owner->balance)]) : __('messages.agency_take_back_hint', ['balance' => $money($balanceMember->balance)]) }}</p>
                </div>
                <div class="px-6 py-5 space-y-4">
                    <div>
                        <label class="block text-xs font-bold text-gray-700 mb-1.5">{{ __('messages.agency_amount') }} (₺)</label>
                        <input type="number" min="0.01" step="0.01" dir="ltr" wire:model="balanceAmount" autofocus class="{{ $inputClass }} text-lg font-black">
                        @error('balanceAmount') <span class="text-rose-500 text-xs font-bold">{{ $message }}</span> @enderror
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-700 mb-1.5">{{ __('messages.agency_note') }}</label>
                        <input type="text" wire:model="balanceNote" maxlength="150" class="{{ $inputClass }}">
                    </div>
                </div>
                <div class="flex flex-row-reverse sm:flex-row sm:justify-end gap-3 px-6 py-4 border-t border-slate-100 bg-slate-50/70 sm:rounded-b-3xl">
                    <button type="button" wire:click="closeModals" class="flex-1 sm:flex-none px-6 py-2.5 rounded-xl text-sm font-bold text-slate-600 bg-white border border-slate-200 hover:bg-slate-100 transition">{{ __('messages.sim_cancel') }}</button>
                    <button type="submit" wire:loading.attr="disabled" wire:target="saveBalance" class="flex-[2] sm:flex-none px-8 py-2.5 rounded-xl text-sm font-black text-white {{ $isTopUp ? 'bg-emerald-600 hover:bg-emerald-700' : 'bg-slate-800 hover:bg-slate-900' }} shadow-sm transition disabled:opacity-60">{{ $isTopUp ? __('messages.agency_top_up') : __('messages.agency_take_back') }}</button>
                </div>
            </form>
        </div>
    @endif

    {{-- API key for one user --}}
    @if($apiMember)
        <div class="fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-sm flex items-end sm:items-center justify-center sm:p-4" wire:key="member-api">
            <div class="bg-white w-full sm:max-w-lg rounded-t-3xl sm:rounded-3xl shadow-xl max-h-[100dvh] overflow-y-auto" @keydown.escape.window="$wire.closeModals()">
                <div class="px-6 pt-6 pb-4 border-b border-slate-100 flex items-start justify-between gap-3">
                    <div>
                        <h3 class="text-lg font-black text-slate-800">🔌 API · {{ $apiMember->name }}</h3>
                        <p class="text-xs text-slate-500 mt-1 leading-relaxed">{{ __('messages.agency_api_hint') }}</p>
                    </div>
                    <a href="{{ route('api.docs') }}" target="_blank" rel="noopener" class="shrink-0 text-[11px] font-bold text-primary-600 hover:underline">{{ __('messages.api_docs_link') }}</a>
                </div>
                <div class="px-6 py-5 space-y-4">
                    @if (session()->has('agency_api_success'))
                        <div class="p-3 bg-green-50 text-green-700 rounded-xl border border-green-100 text-xs font-bold">{{ session('agency_api_success') }}</div>
                    @endif

                    @if($newApiToken)
                        <div class="rounded-xl border border-amber-200 bg-amber-50 p-3" x-data="{ copied: false }">
                            <div class="text-xs font-black text-amber-900 mb-2">{{ __('messages.agency_api_key_once') }}</div>
                            <div class="flex items-center gap-2">
                                <code class="flex-1 min-w-0 break-all text-xs font-mono bg-white rounded-lg border border-amber-200 px-2 py-1.5" dir="ltr">{{ $newApiToken }}</code>
                                <button type="button" @click="navigator.clipboard.writeText(@js($newApiToken)); copied = true; setTimeout(() => copied = false, 2000)" class="shrink-0 px-3 py-1.5 rounded-lg text-xs font-black text-white bg-amber-500 hover:bg-amber-600">
                                    <span x-show="!copied">{{ __('messages.agency_copy_link') }}</span><span x-show="copied" x-cloak>✓</span>
                                </button>
                            </div>
                        </div>
                    @elseif($apiMember->api_enabled && $apiMember->hasApiToken())
                        <div class="text-sm font-bold text-emerald-700">✓ {{ __('messages.agency_api_active', ['hint' => $apiMember->api_token_hint]) }}</div>
                    @else
                        <div class="text-sm font-bold text-slate-500">{{ __('messages.agency_api_none') }}</div>
                    @endif

                    <div class="flex flex-wrap gap-2">
                        <button type="button" wire:click="issueApiKey" wire:confirm="{{ $apiMember->hasApiToken() ? __('messages.agency_api_replace_confirm') : '' }}" class="px-4 py-2 rounded-xl text-xs font-black text-white bg-slate-800 hover:bg-slate-900 transition">
                            {{ $apiMember->hasApiToken() ? __('messages.agency_api_new_key') : __('messages.agency_api_create_key') }}
                        </button>
                        @if($apiMember->hasApiToken())
                            <button type="button" wire:click="revokeApiKey" class="px-4 py-2 rounded-xl text-xs font-bold text-rose-600 bg-rose-50 hover:bg-rose-100 transition">{{ __('messages.agency_api_revoke') }}</button>
                        @endif
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-gray-700 mb-1.5">{{ __('messages.agency_api_ips') }}</label>
                        <div class="flex gap-2">
                            <input type="text" dir="ltr" wire:model="apiAllowedIps" placeholder="1.2.3.4, 5.6.7.8" class="{{ $inputClass }} font-mono">
                            <button type="button" wire:click="saveApiIps" class="shrink-0 px-4 rounded-xl text-xs font-bold text-slate-700 bg-slate-100 hover:bg-slate-200">{{ __('messages.sim_save') }}</button>
                        </div>
                        <p class="text-[11px] text-slate-400 mt-1">{{ __('messages.agency_api_ips_hint') }}</p>
                        @error('apiAllowedIps') <span class="text-rose-500 text-xs font-bold">{{ $message }}</span> @enderror
                    </div>
                </div>
                <div class="px-6 py-4 border-t border-slate-100 flex justify-end">
                    <button type="button" wire:click="closeModals" class="px-6 py-2.5 rounded-xl text-sm font-bold text-slate-600 bg-slate-100 hover:bg-slate-200 transition">{{ __('messages.agency_close') }}</button>
                </div>
            </div>
        </div>
    @endif

    {{-- Statement of one user --}}
    @if($statementMember)
        <div class="fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-sm flex items-end sm:items-center justify-center sm:p-4" wire:key="member-statement">
            <div class="bg-white w-full sm:max-w-2xl rounded-t-3xl sm:rounded-3xl shadow-xl flex flex-col max-h-[100dvh] sm:max-h-[calc(100dvh-2rem)]" @keydown.escape.window="$wire.closeModals()">
                <div class="shrink-0 px-6 pt-6 pb-4 border-b border-slate-100 flex items-center justify-between gap-3">
                    <h3 class="text-lg font-black text-slate-800">{{ __('messages.agency_statement') }} · {{ $statementMember->name }}</h3>
                    <span class="text-sm font-black text-slate-800" dir="ltr">{{ $money($statementMember->balance) }} ₺</span>
                </div>
                <div class="flex-1 min-h-0 overflow-y-auto divide-y divide-slate-100">
                    @forelse($statement as $tx)
                        <div class="px-6 py-3 flex items-start justify-between gap-4 text-sm">
                            <div class="min-w-0">
                                <div class="font-bold text-slate-700 break-words">{{ $tx->notes ?: '—' }}</div>
                                <div class="text-[11px] text-slate-400 mt-0.5" dir="ltr">{{ $tx->created_at?->format('Y-m-d H:i') }}</div>
                            </div>
                            <div class="shrink-0 text-end">
                                <div class="font-black {{ (float) $tx->amount < 0 ? 'text-rose-600' : 'text-emerald-600' }}" dir="ltr">{{ (float) $tx->amount > 0 ? '+' : '' }}{{ $money($tx->amount) }}</div>
                                <div class="text-[11px] text-slate-400" dir="ltr">{{ $money($tx->balance_after) }}</div>
                            </div>
                        </div>
                    @empty
                        <div class="px-6 py-10 text-center text-slate-400 font-bold">{{ __('messages.agency_statement_empty') }}</div>
                    @endforelse
                </div>
                <div class="shrink-0 px-6 py-4 border-t border-slate-100 flex justify-end">
                    <button type="button" wire:click="closeModals" class="px-6 py-2.5 rounded-xl text-sm font-bold text-slate-600 bg-slate-100 hover:bg-slate-200 transition">{{ __('messages.agency_close') }}</button>
                </div>
            </div>
        </div>
    @endif
</div>
