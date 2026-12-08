<div class="min-h-screen flex bg-[#f8f9fc] font-sans {{ app()->getLocale() == 'ar' ? 'text-right' : 'text-left' }}"
    dir="{{ app()->getLocale() == 'ar' ? 'rtl' : 'ltr' }}"
    x-data="{ rejectModal: false, rejectId: null, rejectNotes: '', mobileMenuOpen: false }" wire:init="autoSyncRates">
    <!-- Mobile overlay -->
    <div x-show="mobileMenuOpen" @click="mobileMenuOpen = false" x-cloak
        class="fixed inset-0 bg-slate-900/50 z-30 md:hidden backdrop-blur-sm transition-opacity"></div>

    <!-- Modern Sidebar -->
    <aside
        :class="mobileMenuOpen ? 'translate-x-0' : 'translate-x-full rtl:translate-x-full ltr:-translate-x-full md:translate-x-0 md:rtl:translate-x-0 md:ltr:translate-x-0'"
        class="w-[280px] shrink-0 bg-white border-x border-slate-100 flex-col flex shadow-[4px_0_24px_rgba(0,0,0,0.02)] z-40 fixed md:sticky md:top-0 inset-y-0 right-0 rtl:right-0 ltr:left-0 transition-transform duration-300 ease-in-out h-screen">
        <!-- Logo Area -->
        <div class="h-28 flex items-center justify-between px-8">
            <div class="flex items-center">
                <img src="{{ asset('logo.png?v=2') }}" alt="Teacher VC" class="h-10 object-contain mr-2">
                <span class="mr-3 font-black text-2xl text-slate-800 tracking-tight">Teacher VC</span>
            </div>
            <!-- Close Mobile Menu -->
            <button @click="mobileMenuOpen = false" class="md:hidden text-slate-400 hover:text-slate-600">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12">
                    </path>
                </svg>
            </button>
        </div>

        <div
            class="px-8 text-xs font-bold text-slate-400 mb-2 uppercase tracking-wider flex justify-between items-center">
            <span>{{ __('messages.menu') }}</span>
            <!-- Auto Sync Indicator -->
            <div wire:loading wire:target="autoSyncRates" class="flex items-center text-primary-500">
                <svg class="animate-spin h-3 w-3 mr-1" xmlns="http://www.w3.org/2000/svg" fill="none"
                    viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                    <path class="opacity-75" fill="currentColor"
                        d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z">
                    </path>
                </svg>
            </div>
        </div>

        <!-- Navigation Links -->
        <nav class="flex-1 px-4 py-2 space-y-1.5 overflow-y-auto">
            @if(in_array($systemContext, ['transfers', 'both']))
            <button wire:click="$set('activeTab', 'dashboard')"
                class="w-full flex items-center px-4 py-3.5 rounded-2xl transition-all {{ $activeTab === 'dashboard' ? 'bg-primary-50 text-primary-600 font-bold' : 'text-slate-500 hover:bg-slate-50 hover:text-slate-800 font-semibold' }}">
                <svg class="w-5 h-5 ml-4 {{ $activeTab === 'dashboard' ? 'text-primary-600' : 'text-slate-400' }}"
                    fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6">
                    </path>
                </svg>
                {{ __('messages.home') }}
            </button>
            <button wire:click="$set('activeTab', 'new_transfer')"
                class="w-full flex items-center px-4 py-3.5 rounded-2xl transition-all {{ $activeTab === 'new_transfer' ? 'bg-primary-50 text-primary-600 font-bold' : 'text-slate-500 hover:bg-slate-50 hover:text-slate-800 font-semibold' }}">
                <svg class="w-5 h-5 ml-4 {{ $activeTab === 'new_transfer' ? 'text-primary-600' : 'text-slate-400' }}"
                    fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M12 6v6m0 0v6m0-6h6m-6 0H6"></path>
                </svg>
                {{ __('messages.new_transfer_menu') }}
            </button>
            <button wire:click="$set('activeTab', 'ledger')"
                class="w-full flex items-center px-4 py-3.5 rounded-2xl transition-all {{ $activeTab === 'ledger' ? 'bg-primary-50 text-primary-600 font-bold' : 'text-slate-500 hover:bg-slate-50 hover:text-slate-800 font-semibold' }}">
                <svg class="w-5 h-5 ml-4 {{ $activeTab === 'ledger' ? 'text-primary-600' : 'text-slate-400' }}"
                    fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01">
                    </path>
                </svg>
                {{ __('messages.ledger') }}
            </button>
            <button wire:click="$set('activeTab', 'rates')"
                class="w-full flex items-center px-4 py-3.5 rounded-2xl transition-all {{ $activeTab === 'rates' ? 'bg-primary-50 text-primary-600 font-bold' : 'text-slate-500 hover:bg-slate-50 hover:text-slate-800 font-semibold' }}">
                <svg class="w-5 h-5 ml-4 {{ $activeTab === 'rates' ? 'text-primary-600' : 'text-slate-400' }}"
                    fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"></path>
                </svg>
                {{ __('messages.exchange_rates_menu') }}
            </button>
            @can('manage_users')
                <button wire:click="$set('activeTab', 'users')"
                    class="w-full flex items-center px-4 py-3.5 rounded-2xl transition-all {{ $activeTab === 'users' ? 'bg-primary-50 text-primary-600 font-bold' : 'text-slate-500 hover:bg-slate-50 hover:text-slate-800 font-semibold' }}">
                    <svg class="w-5 h-5 ml-4 {{ $activeTab === 'users' ? 'text-primary-600' : 'text-slate-400' }}"
                        fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z">
                        </path>
                    </svg>
                    {{ __('messages.system_settings_menu') }}
                </button>
                <button wire:click="$set('activeTab', 'agencies')"
                    class="w-full flex items-center px-4 py-3.5 rounded-2xl transition-all {{ $activeTab === 'agencies' ? 'bg-primary-50 text-primary-600 font-bold' : 'text-slate-500 hover:bg-slate-50 hover:text-slate-800 font-semibold' }}">
                    <svg class="w-5 h-5 ml-4 {{ $activeTab === 'agencies' ? 'text-primary-600' : 'text-slate-400' }}"
                        fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h.01M7 3h5a1.99 1.99 0 011.414.586l7 7a2 2 0 010 2.828l-5 5a2 2 0 01-2.828 0l-7-7A1.99 1.99 0 013 10V5a2 2 0 012-2z"></path>
                    </svg>
                    {{ __('messages.agencies_title') }}
                </button>
                <button wire:click="$set('activeTab', 'role_settings')"
                    class="w-full flex items-center px-4 py-3.5 rounded-2xl transition-all {{ $activeTab === 'role_settings' ? 'bg-primary-50 text-primary-600 font-bold' : 'text-slate-500 hover:bg-slate-50 hover:text-slate-800 font-semibold' }}">
                    <svg class="w-5 h-5 ml-4 {{ $activeTab === 'role_settings' ? 'text-primary-600' : 'text-slate-400' }}"
                        fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z">
                        </path>
                    </svg>
                    {{ __('messages.roles_and_permissions') }}
                </button>
            @endcan
            {{-- «إرسال إشعار»: news and offers to the phones of our customers (our main admin only) --}}
            @role('Super Admin')
                <button wire:click="$set('activeTab', 'push_broadcast')"
                    class="w-full flex items-center px-4 py-3.5 rounded-2xl transition-all {{ $activeTab === 'push_broadcast' ? 'bg-primary-50 text-primary-600 font-bold' : 'text-slate-500 hover:bg-slate-50 hover:text-slate-800 font-semibold' }}">
                    <svg class="w-5 h-5 ml-4 {{ $activeTab === 'push_broadcast' ? 'text-primary-600' : 'text-slate-400' }}"
                        fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"></path>
                    </svg>
                    {{ __('messages.push_broadcast_menu') }}
                </button>
                {{-- «كروبات واتساب»: the transfers and package orders groups, changed here instead of .env --}}
                <button wire:click="$set('activeTab', 'whatsapp_groups')"
                    class="w-full flex items-center px-4 py-3.5 rounded-2xl transition-all {{ $activeTab === 'whatsapp_groups' ? 'bg-primary-50 text-primary-600 font-bold' : 'text-slate-500 hover:bg-slate-50 hover:text-slate-800 font-semibold' }}">
                    <svg class="w-5 h-5 ml-4 {{ $activeTab === 'whatsapp_groups' ? 'text-primary-600' : 'text-slate-400' }}"
                        fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M17 8h2a2 2 0 012 2v6a2 2 0 01-2 2h-2v4l-4-4H9a1.994 1.994 0 01-1.414-.586m0 0L11 14h4a2 2 0 002-2V6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2v4l.586-.586z"></path>
                    </svg>
                    {{ __('messages.wa_groups_menu') }}
                </button>
            @endrole
            @can('manage_commissions')
                <!-- Transfer Commissions -->
                <button wire:click="$set('activeTab', 'transfer_commissions')"
                    class="w-full flex items-center px-4 py-3.5 rounded-2xl transition-all {{ $activeTab === 'transfer_commissions' ? 'bg-primary-50 text-primary-600 font-bold' : 'text-slate-500 hover:bg-slate-50 hover:text-slate-800 font-semibold' }}">
                    <svg class="w-5 h-5 ml-4 {{ $activeTab === 'transfer_commissions' ? 'text-primary-600' : 'text-slate-400' }}"
                        fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z">
                        </path>
                    </svg>
                    {{ __('messages.transfer_commissions') }}
                </button>
            @endcan
            <div class="h-px bg-slate-100 my-2"></div>
            <!-- New Features -->
            @role('Super Admin')
                <button wire:click="$set('activeTab', 'deposit_requests')"
                    class="w-full flex items-center px-4 py-3.5 rounded-2xl transition-all {{ $activeTab === 'deposit_requests' ? 'bg-primary-50 text-primary-600 font-bold' : 'text-slate-500 hover:bg-slate-50 hover:text-slate-800 font-semibold' }}">
                    <svg class="w-5 h-5 ml-4 {{ $activeTab === 'deposit_requests' ? 'text-primary-600' : 'text-slate-400' }}"
                        fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z">
                        </path>
                    </svg>
                    {{ __('messages.deposit_requests') }}
                </button>
                <button wire:click="$set('activeTab', 'balance_management')"
                    class="w-full flex items-center px-4 py-3.5 rounded-2xl transition-all {{ $activeTab === 'balance_management' ? 'bg-primary-50 text-primary-600 font-bold' : 'text-slate-500 hover:bg-slate-50 hover:text-slate-800 font-semibold' }}">
                    <svg class="w-5 h-5 ml-4 {{ $activeTab === 'balance_management' ? 'text-primary-600' : 'text-slate-400' }}"
                        fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z">
                        </path>
                    </svg>
                    {{ __('messages.balance_and_limits') }}
                </button>
                <button wire:click="$set('activeTab', 'payments_log')"
                    class="w-full flex items-center px-4 py-3.5 rounded-2xl transition-all {{ $activeTab === 'payments_log' ? 'bg-primary-50 text-primary-600 font-bold' : 'text-slate-500 hover:bg-slate-50 hover:text-slate-800 font-semibold' }}">
                    <svg class="w-5 h-5 ml-4 {{ $activeTab === 'payments_log' ? 'text-primary-600' : 'text-slate-400' }}"
                        fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z">
                        </path>
                    </svg>
                    {{ __('messages.payments_log') }}
                </button>
            @endrole
            @endif

            @if(in_array($systemContext, ['invoices', 'both']))
                <button wire:click="$set('activeTab', 'bill_payments')"
                    class="w-full flex items-center px-4 py-3.5 rounded-2xl transition-all {{ $activeTab === 'bill_payments' ? 'bg-primary-50 text-primary-600 font-bold' : 'text-slate-500 hover:bg-slate-50 hover:text-slate-800 font-semibold' }}">
                    <svg class="w-5 h-5 ml-4 {{ $activeTab === 'bill_payments' ? 'text-primary-600' : 'text-slate-400' }}"
                        fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4">
                        </path>
                    </svg>
                    {{ __('messages.bill_payments_system') }}
                </button>
                @can('manage_commissions')
                    <button wire:click="$set('activeTab', 'billing_commissions')"
                        class="w-full flex items-center px-4 py-3.5 rounded-2xl transition-all {{ $activeTab === 'billing_commissions' ? 'bg-primary-50 text-primary-600 font-bold' : 'text-slate-500 hover:bg-slate-50 hover:text-slate-800 font-semibold' }}">
                        <svg class="w-5 h-5 ml-4 {{ $activeTab === 'billing_commissions' ? 'text-primary-600' : 'text-slate-400' }}"
                            fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M9 14l6-6m-5.5.5h.01m4.99 5h.01M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16l3.5-2 3.5 2 3.5-2 3.5 2zM10 8.5a.5.5 0 11-1 0 .5.5 0 011 0zm5 5a.5.5 0 11-1 0 .5.5 0 011 0z">
                            </path>
                        </svg>
                        {{ __('messages.billing_commissions') }}
                    </button>
                @endcan
                <button wire:click="$set('activeTab', 'bill_payments_history')"
                    class="w-full flex items-center px-4 py-3.5 rounded-2xl transition-all {{ $activeTab === 'bill_payments_history' ? 'bg-primary-50 text-primary-600 font-bold' : 'text-slate-500 hover:bg-slate-50 hover:text-slate-800 font-semibold' }}">
                    <svg class="w-5 h-5 ml-4 {{ $activeTab === 'bill_payments_history' ? 'text-primary-600' : 'text-slate-400' }}"
                        fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z">
                        </path>
                    </svg>
                    {{ __('messages.bill_payments_history') }}
                </button>
                @can('manage_commissions') <!-- Super Admin or permitted roles -->
                    <button wire:click="$set('activeTab', 'company_logos')"
                        class="w-full flex items-center px-4 py-3.5 rounded-2xl transition-all {{ $activeTab === 'company_logos' ? 'bg-primary-50 text-primary-600 font-bold' : 'text-slate-500 hover:bg-slate-50 hover:text-slate-800 font-semibold' }}">
                        <svg class="w-5 h-5 ml-4 {{ $activeTab === 'company_logos' ? 'text-primary-600' : 'text-slate-400' }}"
                            fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"></path>
                        </svg>
                        إدارة شعارات الفواتير
                    </button>
                    <button wire:click="$set('activeTab', 'api_settings')"
                        class="w-full flex items-center px-4 py-3.5 rounded-2xl transition-all {{ $activeTab === 'api_settings' ? 'bg-primary-50 text-primary-600 font-bold' : 'text-slate-500 hover:bg-slate-50 hover:text-slate-800 font-semibold' }}">
                        <svg class="w-5 h-5 ml-4 {{ $activeTab === 'api_settings' ? 'text-primary-600' : 'text-slate-400' }}"
                            fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"></path>
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
                        </svg>
                        إعدادات الـ API
                    </button>
                @endcan
            @endif
            
            @if(in_array($systemContext, ['sims', 'both']))
                <div class="h-px bg-slate-100 my-2"></div>
                <button wire:click="$set('activeTab', 'sim_buy')"
                    class="w-full flex items-center px-4 py-3.5 rounded-2xl transition-all {{ $activeTab === 'sim_buy' ? 'bg-primary-50 text-primary-600 font-bold' : 'text-slate-500 hover:bg-slate-50 hover:text-slate-800 font-semibold' }}">
                    <svg class="w-5 h-5 ml-4 {{ $activeTab === 'sim_buy' ? 'text-primary-600' : 'text-slate-400' }}"
                        fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 3h6l4 4v12a2 2 0 01-2 2H8a2 2 0 01-2-2V5a2 2 0 012-2z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 11h6v6H9z"></path>
                    </svg>
                    {{ __('messages.sim_buy_package') }}
                </button>
                <button wire:click="$set('activeTab', 'sim_orders')"
                    class="w-full flex items-center px-4 py-3.5 rounded-2xl transition-all {{ $activeTab === 'sim_orders' ? 'bg-primary-50 text-primary-600 font-bold' : 'text-slate-500 hover:bg-slate-50 hover:text-slate-800 font-semibold' }}">
                    <svg class="w-5 h-5 ml-4 {{ $activeTab === 'sim_orders' ? 'text-primary-600' : 'text-slate-400' }}"
                        fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01"></path>
                    </svg>
                    {{ __('messages.sim_orders') }}
                    @if($simPendingCount > 0)
                        <span class="ms-auto bg-amber-400 text-white text-[11px] font-black min-w-[22px] h-[22px] px-1.5 rounded-full flex items-center justify-center">{{ $simPendingCount }}</span>
                    @endif
                </button>
                @can('manage_sims')
                <button wire:click="$set('activeTab', 'sim_packages')"
                    class="w-full flex items-center px-4 py-3.5 rounded-2xl transition-all {{ $activeTab === 'sim_packages' ? 'bg-primary-50 text-primary-600 font-bold' : 'text-slate-500 hover:bg-slate-50 hover:text-slate-800 font-semibold' }}">
                    <svg class="w-5 h-5 ml-4 {{ $activeTab === 'sim_packages' ? 'text-primary-600' : 'text-slate-400' }}"
                        fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z"></path>
                    </svg>
                    {{ __('messages.sim_manage_packages') }}
                </button>
                <button wire:click="$set('activeTab', 'sim_kontor')"
                    class="w-full flex items-center px-4 py-3.5 rounded-2xl transition-all {{ $activeTab === 'sim_kontor' ? 'bg-primary-50 text-primary-600 font-bold' : 'text-slate-500 hover:bg-slate-50 hover:text-slate-800 font-semibold' }}">
                    <svg class="w-5 h-5 ml-4 {{ $activeTab === 'sim_kontor' ? 'text-primary-600' : 'text-slate-400' }}"
                        fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1"></path>
                    </svg>
                    {{ __('messages.kontor_menu') }}
                </button>
                @endcan
                <a href="{{ route('sims.balance') }}" target="_blank" rel="noopener"
                    class="w-full flex items-center px-4 py-3.5 rounded-2xl transition-all text-slate-500 hover:bg-slate-50 hover:text-slate-800 font-semibold">
                    <svg class="w-5 h-5 ml-4 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
                    </svg>
                    {{ __('messages.sim_check_balance') }}
                    <svg class="w-3.5 h-3.5 ms-auto text-slate-300 rtl:-scale-x-100" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"></path></svg>
                </a>
            @endif

            @if($systemContext !== 'both')
                <div class="h-px bg-slate-100 my-4"></div>
                <a href="{{ route('apps') }}" wire:navigate class="w-full flex items-center justify-center px-4 py-3 rounded-2xl transition-all text-indigo-500 hover:bg-indigo-50 hover:text-indigo-600 font-bold border border-indigo-100">
                    <svg class="w-5 h-5 ml-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zM14 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z"></path></svg>
                    تغيير النظام
                </a>
            @endif
        </nav>

        <!-- Help Center Card -->
        <div class="p-6 mt-auto">
            <div
                class="bg-gradient-to-r from-primary-500 to-primary-600 rounded-[28px] p-6 text-white text-center shadow-soft-xl relative overflow-hidden">
                <div class="absolute -right-4 -top-4 w-20 h-20 rounded-full bg-white/20 blur-2xl"></div>
                <div class="absolute -left-4 -bottom-4 w-16 h-16 rounded-full bg-black/10 blur-xl"></div>

                <div
                    class="w-10 h-10 bg-white rounded-full flex items-center justify-center mx-auto mb-3 shadow-sm relative z-10">
                    <span class="text-primary-600 font-bold text-lg">?</span>
                </div>

                <h4 class="font-bold text-base mb-1 relative z-10">{{ __('messages.help_center') }}</h4>
                <p class="text-[11px] text-white/80 mb-4 relative z-10 leading-tight">{{ __('messages.help_desc') }}</p>
                <button
                    class="w-full py-2.5 bg-white text-primary-600 rounded-xl text-xs font-black shadow-sm relative z-10 transition hover:bg-gray-50">{{ __('messages.go_to_center') }}</button>
            </div>
        </div>
    </aside>

    <!-- Main Content Area -->
    <main class="flex-1 flex flex-col overflow-hidden relative">

        <!-- Top Header -->
        <header class="bg-transparent px-4 md:px-10 pt-4 md:pt-6 pb-2">
            <div class="flex items-center justify-between">

                <!-- Hamburger (Mobile Only) -->
                <button @click="mobileMenuOpen = true" class="md:hidden text-slate-800 p-2 -mr-2">
                    <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M4 6h16M4 12h16M4 18h16"></path>
                    </svg>
                </button>

                <!-- Desktop Welcome Text -->
                <div class="hidden md:block">
                    <h1 class="text-[28px] font-black text-slate-800 tracking-tight flex items-center">
                        @if($activeTab === 'dashboard')
                            <span class="text-primary-600 ml-2">{{ __('messages.welcome_to') }}</span>
                        @endif
                        @if($activeTab === 'new_transfer') <span
                        class="text-primary-600 ml-2">{{ __('messages.new_transfer') }}</span> @endif
                        @if($activeTab === 'ledger') <span
                        class="text-primary-600 ml-2">{{ __('messages.transactions') }}</span> @endif
                        @if($activeTab === 'rates') <span
                        class="text-primary-600 ml-2">{{ __('messages.exchange_rates') }}</span> @endif
                        @if($activeTab === 'users') <span
                        class="text-primary-600 ml-2">{{ __('messages.system_settings') }}</span> @endif
                        @if($activeTab === 'agencies') <span class="text-primary-600 ml-2">{{ __('messages.agencies_title') }}</span> @endif
                        @if($activeTab === 'role_settings') <span class="text-primary-600 ml-2">{{ __('messages.roles_and_permissions') }}</span> @endif
                        @if($activeTab === 'push_broadcast') <span class="text-primary-600 ml-2">{{ __('messages.push_broadcast_menu') }}</span> @endif
                        @if($activeTab === 'whatsapp_groups') <span class="text-primary-600 ml-2">{{ __('messages.wa_groups_menu') }}</span> @endif
                        @if($activeTab === 'commissions') <span
                        class="text-primary-600 ml-2">{{ __('messages.commissions') }}</span> @endif
                        @if($activeTab === 'deposit_requests') <span class="text-primary-600 ml-2">{{ __('messages.deposit_requests_title') }}</span> @endif
                        @if($activeTab === 'balance_management') <span class="text-primary-600 ml-2">{{ __('messages.balance_and_limits') }}</span> @endif
                        @if($activeTab === 'payments_log') <span class="text-primary-600 ml-2">{{ __('messages.payments_log') }}</span> @endif
                        @if($activeTab === 'bill_payments') <span class="text-primary-600 ml-2">{{ __('messages.bill_payments_system') ?? 'نظام تسديد الفواتير' }}</span> @endif
                        @if($activeTab === 'billing_commissions') <span class="text-primary-600 ml-2">{{ __('messages.billing_commissions') ?? 'عمولات الفواتير' }}</span> @endif
                        @if($activeTab === 'bill_payments_history') <span class="text-primary-600 ml-2">{{ __('messages.bill_payments_history') ?? 'سجل الفواتير' }}</span> @endif
                        @if($activeTab === 'api_settings') <span class="text-primary-600 ml-2">إعدادات الـ API للفواتير</span> @endif
                        @if($activeTab === 'sim_buy') <span class="text-primary-600 ml-2">{{ __('messages.sim_buy_package') }}</span> @endif
                        @if($activeTab === 'sim_orders') <span class="text-primary-600 ml-2">{{ __('messages.sim_orders') }}</span> @endif
                        @if($activeTab === 'sim_packages') <span class="text-primary-600 ml-2">{{ __('messages.sim_manage_packages') }}</span> @endif
                        @if($activeTab === 'sim_kontor') <span class="text-primary-600 ml-2">{{ __('messages.kontor_title') }}</span> @endif
                    </h1>
                    <p class="text-sm text-slate-400 font-medium mt-1">
                        @if($activeTab === 'dashboard')
                        {{ __('messages.hello_welcome_back', ['name' => auth()->user()->name]) }} @else
                        {{ __('messages.manage_details_here') }} @endif
                    </p>
                </div>

                <!-- Right Side Icons -->
                <div class="flex items-center space-x-1 md:space-x-4 space-x-reverse">

                    <livewire:notification-dropdown />

                    @unless(auth()->user()->hasRole('Super Admin'))
                        <div class="flex items-center px-3 py-1.5 md:px-5 md:py-2 mx-1 md:mx-2 bg-slate-50 border border-slate-200 rounded-2xl shadow-sm">
                            <div class="flex flex-col items-end justify-center">
                                <span class="text-[9px] md:text-[11px] font-bold text-slate-400 mb-0.5 uppercase tracking-wide">الرصيد المتاح</span>
                                <span class="text-base md:text-xl font-black {{ auth()->user()->balance >= 0 ? 'text-emerald-600' : 'text-rose-600' }} flex items-center gap-1.5" dir="ltr">
                                    <span class="text-base md:text-lg" title="TRY">🇹🇷</span>
                                    {{ number_format(abs(auth()->user()->balance), 2) }}
                                    <span class="text-[10px] md:text-xs">TRY</span>
                                </span>
                            </div>
                        </div>
                    @endunless

                    <a href="{{ route('profile') }}" title="{{ __('messages.profile') }}"
                        class="flex items-center cursor-pointer gap-2 md:gap-3 hover:opacity-80 transition bg-slate-50 hover:bg-slate-100 px-1.5 md:px-3 py-1.5 md:py-2 rounded-xl border border-slate-100">
                        <div class="text-left hidden md:block" dir="ltr">
                            <div class="text-sm font-bold text-slate-800">{{ auth()->user()->name }}</div>
                            <div class="text-[11px] font-bold text-slate-400 mt-0.5">{{ __('messages.system_admin') }}
                            </div>
                        </div>
                        <div
                            class="w-8 h-8 md:w-10 md:h-10 rounded-full bg-gradient-to-tr from-orange-400 to-pink-500 shadow-sm border border-white flex items-center justify-center text-white font-bold text-sm md:text-base">
                            {{ mb_substr(auth()->user()->name, 0, 1) }}
                        </div>
                    </a>

                    <!-- Language Switcher -->
                    <div class="relative" x-data="{ openLang: false }" wire:ignore>
                        <button @click="openLang = !openLang" @click.away="openLang = false"
                            class="px-2 md:px-3 py-1.5 md:py-2 text-slate-500 hover:text-primary-600 hover:bg-primary-50 transition-all flex items-center gap-1 md:gap-2 rounded-xl border border-slate-100 shadow-sm bg-white">
                            <svg class="w-4 h-4 md:w-5 md:h-5 text-primary-500 hidden md:inline" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M3.055 11H5a2 2 0 012 2v1a2 2 0 002 2 2 2 0 012 2v2.945M8 3.935V5.5A2.5 2.5 0 0010.5 8h.5a2 2 0 012 2 2 2 0 104 0 2 2 0 012-2h1.064M15 20.488V18a2 2 0 012-2h3.064M21 12a9 9 0 11-18 0 9 9 0 0118 0z">
                                </path>
                            </svg>
                            @php
                                $currentLocale = app()->getLocale();
                                $flags = ['ar' => '🇸🇦', 'en' => '🇬🇧', 'tr' => '🇹🇷'];
                            @endphp
                            <span class="text-sm md:text-base">{{ $flags[$currentLocale] ?? '🌐' }}</span>
                            <span class="text-xs font-bold uppercase hidden md:inline">{{ $currentLocale }}</span>
                            <svg class="w-3 h-3 text-slate-400 hidden md:inline" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M19 9l-7 7-7-7"></path>
                            </svg>
                        </button>

                        <div x-show="openLang" style="display: none;"
                            class="absolute left-0 mt-2 w-36 bg-white border border-slate-100 rounded-xl shadow-lg z-50 overflow-hidden py-1">
                            @foreach(LaravelLocalization::getSupportedLocales() as $localeCode => $properties)
                                <a rel="alternate" hreflang="{{ $localeCode }}"
                                    href="{{ LaravelLocalization::getLocalizedURL($localeCode, null, [], true) }}"
                                    class="flex items-center gap-3 px-4 py-2 text-sm font-bold transition-colors {{ app()->getLocale() === $localeCode ? 'bg-primary-50 text-primary-600' : 'text-slate-600 hover:bg-slate-50 hover:text-primary-500' }}">
                                    <span class="text-lg">{{ $flags[$localeCode] ?? '🌐' }}</span>
                                    <span>{{ $properties['native'] }}</span>
                                </a>
                            @endforeach
                        </div>
                    </div>

                    <!-- Logout Button -->
                    <button wire:click="logout"
                        class="p-1 md:p-2 text-rose-500 hover:bg-rose-50 rounded-xl transition flex items-center gap-1 md:gap-2 mr-1 md:mr-2"
                        title="{{ __('messages.logout_button') }}">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1">
                            </path>
                        </svg>
                        <span class="text-sm font-bold hidden sm:inline">{{ __('messages.logout') }}</span>
                    </button>
                </div>
            </div>

            <!-- Mobile Welcome Text (Drops below header on small screens) -->
            <div class="md:hidden mt-6 mb-2 px-2">
                <h1 class="text-2xl font-black text-slate-800 tracking-tight flex items-center flex-wrap gap-1">
                    @if($activeTab === 'dashboard')
                        <span class="text-primary-600">{{ __('messages.welcome_to') }}</span>
                    @endif
                    @if($activeTab === 'new_transfer') <span
                    class="text-primary-600">{{ __('messages.new_transfer') }}</span> @endif
                    @if($activeTab === 'ledger') <span class="text-primary-600">{{ __('messages.transactions') }}</span>
                    @endif
                    @if($activeTab === 'rates') <span
                    class="text-primary-600">{{ __('messages.exchange_rates') }}</span> @endif
                    @if($activeTab === 'users') <span
                    class="text-primary-600">{{ __('messages.system_settings') }}</span> @endif
                    @if($activeTab === 'role_settings') <span class="text-primary-600">إدارة الأدوار والصلاحيات</span>
                    @endif
                    @if($activeTab === 'commissions') <span
                    class="text-primary-600">{{ __('messages.commissions') }}</span> @endif
                    @if($activeTab === 'deposit_requests') <span class="text-primary-600">طلبات شحن الرصيد</span> @endif
                    @if($activeTab === 'balance_management') <span class="text-primary-600">إدارة الأرصدة والسقوف</span> @endif
                    @if($activeTab === 'payments_log') <span class="text-primary-600">سجل المدفوعات</span> @endif
                    @if($activeTab === 'bill_payments') <span class="text-primary-600">نظام تسديد الفواتير</span> @endif
                    @if($activeTab === 'billing_commissions') <span class="text-primary-600">عمولات الفواتير</span> @endif
                    @if($activeTab === 'bill_payments_history') <span class="text-primary-600">سجل الفواتير</span> @endif
                    @if($activeTab === 'api_settings') <span class="text-primary-600">إعدادات الـ API</span> @endif
                    @if($activeTab === 'push_broadcast') <span class="text-primary-600">{{ __('messages.push_broadcast_menu') }}</span> @endif
                    @if($activeTab === 'whatsapp_groups') <span class="text-primary-600">{{ __('messages.wa_groups_menu') }}</span> @endif
                    @if($activeTab === 'sim_buy') <span class="text-primary-600">{{ __('messages.sim_buy_package') }}</span> @endif
                    @if($activeTab === 'sim_orders') <span class="text-primary-600">{{ __('messages.sim_orders') }}</span> @endif
                    @if($activeTab === 'sim_packages') <span class="text-primary-600">{{ __('messages.sim_manage_packages') }}</span> @endif
                    @if($activeTab === 'sim_kontor') <span class="text-primary-600">{{ __('messages.kontor_title') }}</span> @endif
                </h1>
                <p class="text-sm text-slate-400 font-medium mt-1">
                    @if($activeTab === 'dashboard')
                    {{ __('messages.hello_welcome_back', ['name' => auth()->user()->name]) }} @else
                    {{ __('messages.manage_details_here') }} @endif
                </p>
            </div>
        </header>

        <!-- Scrollable Content -->
        <div class="flex-1 overflow-y-auto px-4 md:px-10 py-6 pb-20">
            <!-- Telegram Link (Only show if not linked and has permissions) -->
            @if(auth()->user()->hasAnyRole(['Super Admin', 'Agent']) && empty(auth()->user()->telegram_chat_id))
                <livewire:telegram-link />
            @endif

            {{-- Reminder: special Vodafone Cash rates stay fixed, so they are flagged when the general rate changes --}}
            @if($customRatesToReview->isNotEmpty() && $activeTab !== 'users')
                <div class="mb-6 flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3">
                    <div class="text-sm text-amber-900">
                        <span class="font-black">⚠️ {{ __('messages.custom_rate_review_title', ['count' => $customRatesToReview->count()]) }}</span>
                        <span class="text-xs text-amber-800 ms-1">{{ __('messages.custom_rate_review_short') }}</span>
                    </div>
                    <button type="button" wire:click="$set('activeTab', 'users')"
                        class="shrink-0 px-3 py-1.5 rounded-lg text-xs font-bold bg-white border border-amber-300 text-amber-900 hover:bg-amber-100 transition">
                        {{ __('messages.custom_rate_review_open') }}
                    </button>
                </div>
            @endif

            <!-- TAB 1: General Dashboard -->
            @if ($activeTab === 'dashboard')

                <div class="mb-6">
                    <h3 class="text-xl font-bold text-slate-800 mb-1">{{ __('messages.quick_stats') }}</h3>
                    <p class="text-xs text-slate-400">{{ __('messages.branches_balances_overview') }}</p>
                </div>

                <!-- Balance Cards Grid -->
                <div class="grid grid-cols-1 md:grid-cols-3 xl:grid-cols-5 gap-6 mb-8">
                    <!-- TRY Card -->
                    <div
                        class="bg-white rounded-[28px] p-6 flex flex-col items-center justify-between shadow-soft border border-slate-50 transition-transform hover:-translate-y-1">
                        <span class="text-sm text-slate-600 font-bold mb-4">TRY Balance</span>

                        <!-- Decorative Circle mimicking the pie chart -->
                        <div class="w-16 h-16 rounded-full bg-orange-50 flex items-center justify-center mb-4 relative">
                            <svg class="w-8 h-8 text-orange-400" fill="currentColor" viewBox="0 0 24 24">
                                <path
                                    d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm0 18c-4.41 0-8-3.59-8-8s3.59-8 8-8 8 3.59 8 8-3.59 8-8 8z" />
                                <path d="M11 7h2v6h-2zm0 8h2v2h-2z" />
                            </svg>
                            <div class="absolute -top-1 -right-1 bg-white rounded-full p-0.5">
                                <span class="flex h-3 w-3"><span
                                        class="animate-ping absolute inline-flex h-full w-full rounded-full bg-orange-400 opacity-75"></span><span
                                        class="relative inline-flex rounded-full h-3 w-3 bg-orange-500"></span></span>
                            </div>
                        </div>

                        <h3 class="text-2xl font-black text-slate-800 mb-1 tracking-tight">
                            {{ number_format($totalTrySent, 2) }}</h3>
                        <div class="text-[10px] font-bold text-orange-500 uppercase tracking-widest mt-4">
                            {{ __('messages.total_try_spent') }}</div>
                    </div>

                    <!-- USD Card -->
                    <div
                        class="bg-white rounded-[28px] p-6 flex flex-col items-center justify-between shadow-soft border border-slate-50 transition-transform hover:-translate-y-1">
                        <span class="text-sm text-slate-600 font-bold mb-4">USD Balance</span>

                        <div class="w-16 h-16 rounded-full bg-emerald-50 flex items-center justify-center mb-4 relative">
                            <svg class="w-8 h-8 text-emerald-400" fill="currentColor" viewBox="0 0 24 24">
                                <path
                                    d="M11.8 10.9c-2.27-.59-3-1.2-3-2.15 0-1.09 1.01-1.85 2.7-1.85 1.78 0 2.44.85 2.5 2.1h2.21c-.07-1.72-1.12-3.3-3.21-3.81V3h-3v2.16c-1.94.42-3.5 1.68-3.5 3.61 0 2.31 1.91 3.46 4.7 4.13 2.5.6 3 1.48 3 2.41 0 .69-.49 1.79-2.7 1.79-2.06 0-2.87-.92-2.98-2.1h-2.2c.12 2.19 1.76 3.42 3.68 3.83V21h3v-2.15c1.95-.37 3.5-1.5 3.5-3.55 0-2.84-2.43-3.81-4.7-4.4z" />
                            </svg>
                        </div>

                        <h3 class="text-2xl font-black text-slate-800 mb-1 tracking-tight">
                            {{ number_format($totalUsdSent, 2) }}</h3>
                        <div class="text-[10px] font-bold text-emerald-500 uppercase tracking-widest mt-4">
                            {{ __('messages.total_usd_spent') }}</div>
                    </div>

                    <!-- EUR Card -->
                    <div
                        class="bg-white rounded-[28px] p-6 flex flex-col items-center justify-between shadow-soft border border-slate-50 transition-transform hover:-translate-y-1">
                        <span class="text-sm text-slate-600 font-bold mb-4">EUR Balance</span>

                        <div class="w-16 h-16 rounded-full bg-blue-50 flex items-center justify-center mb-4 relative">
                            <svg class="w-8 h-8 text-blue-400" fill="currentColor" viewBox="0 0 24 24">
                                <path
                                    d="M15 18.5c-2.51 0-4.68-1.42-5.76-3.5H15v-2H8.58c-.05-.33-.08-.66-.08-1s.03-.67.08-1H15v-2H9.24C10.32 6.92 12.5 5.5 15 5.5c1.61 0 3.09.59 4.23 1.57L21 4.24C19.41 2.85 17.3 2 15 2 10.3 2 6.36 5.25 5.28 9.5H3v2h2.06c-.04.33-.06.66-.06 1s.02.67.06 1H3v2h2.28C6.36 18.75 10.3 22 15 22c2.3 0 4.41-.85 6-2.24l-1.77-2.83C18.09 17.91 16.61 18.5 15 18.5z" />
                            </svg>
                        </div>

                        <h3 class="text-2xl font-black text-slate-800 mb-1 tracking-tight">
                            {{ number_format($totalEurSent, 2) }}</h3>
                        <div class="text-[10px] font-bold text-blue-500 uppercase tracking-widest mt-4">
                            {{ __('messages.total_eur_spent') }}</div>
                    </div>

                    @can('view_profits')
                        <!-- Profits / Commissions Card -->
                        <div
                            class="bg-gradient-to-br from-purple-500 to-indigo-600 rounded-[28px] p-6 flex flex-col justify-between shadow-soft border border-slate-50 transition-transform hover:-translate-y-1 relative overflow-hidden text-right">
                            <div class="absolute -left-10 -bottom-10 w-32 h-32 rounded-full bg-white/10 blur-2xl"></div>

                            <div>
                                <span
                                    class="text-xs text-white/80 font-bold uppercase tracking-wider">{{ __('messages.total_profits') }}</span>
                                <h3 class="text-3xl font-black text-white mt-2 tracking-tight">
                                    {{ number_format($totalCommissions, 2) }}</h3>
                            </div>

                            <div class="flex justify-between items-end mt-8 relative z-10">
                                <div
                                    class="text-[10px] font-bold text-white/90 uppercase tracking-widest bg-white/20 px-3 py-1.5 rounded-full backdrop-blur-sm">
                                    TRY</div>
                                <svg class="w-10 h-10 text-white/30" fill="currentColor" viewBox="0 0 24 24">
                                    <path
                                        d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm1 15h-2v-2h2v2zm0-4h-2V7h2v6z" />
                                </svg>
                            </div>
                        </div>
                    @endcan

                    <!-- EGP Card (مقوم) -->
                    <div
                        class="bg-gradient-to-br from-primary-700 via-primary-600 to-rose-500 rounded-[28px] p-6 flex flex-col justify-between shadow-soft-xl relative overflow-hidden text-right">
                        <div class="absolute -left-6 -top-6 w-24 h-24 rounded-full bg-white/10 blur-xl"></div>
                        <div class="absolute -right-10 -bottom-10 w-32 h-32 rounded-full bg-white/10 blur-2xl"></div>

                        <div>
                            <span
                                class="text-xs text-white/80 font-bold uppercase tracking-wider">{{ __('messages.vodafone_balance') }}</span>
                            <h3 class="text-3xl font-black text-white mt-2 tracking-tight">
                                {{ number_format($totalEgpPaid, 2) }}</h3>
                        </div>

                        <div class="flex justify-between items-end mt-8 relative z-10">
                            <div
                                class="text-[10px] font-bold text-white/90 uppercase tracking-widest bg-white/20 px-3 py-1.5 rounded-full backdrop-blur-sm">
                                {{ __('messages.excellent_performance') }}</div>
                            <svg class="w-12 h-12 text-white/30" fill="currentColor" viewBox="0 0 24 24">
                                <path
                                    d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2V2h2v2h4V2h2v2zM6 8v12h12V8H6zm2 3h8v2H8v-2zm0 4h5v2H8v-2z" />
                            </svg>
                        </div>
                    </div>
                </div>

                <!-- Incoming Customer Requests Section -->
                <div class="bg-white rounded-3xl p-6 shadow-soft border border-slate-50">
                    <div class="flex justify-between items-center mb-6">
                        <div>
                            <h3 class="text-lg font-bold text-slate-800">{{ __('messages.incoming_requests') }}</h3>
                            <p class="text-xs text-slate-400 mt-1">{{ __('messages.pending_customer_requests_today') }}</p>
                        </div>
                        <button wire:click="$set('activeTab', 'ledger')"
                            class="px-4 py-2 bg-slate-50 hover:bg-slate-100 text-slate-600 rounded-xl text-xs font-bold transition">{{ __('messages.view_all') }}</button>
                    </div>

                    @if (session()->has('request_success'))
                        <div
                            class="mb-4 p-3 bg-emerald-50 text-emerald-800 text-sm font-bold rounded-xl border border-emerald-100 flex items-center">
                            <svg class="w-5 h-5 ml-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>
                            </svg>
                            {{ session('request_success') }}
                        </div>
                    @endif
                    @if (session()->has('request_error'))
                        <div
                            class="mb-4 p-3 bg-rose-50 text-rose-800 text-sm font-bold rounded-xl border border-rose-100 flex items-center">
                            <svg class="w-5 h-5 ml-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12">
                                </path>
                            </svg>
                            {{ session('request_error') }}
                        </div>
                    @endif

                    <div class="overflow-x-auto">
                        <table class="w-full text-sm text-right">
                            <thead class="text-xs text-slate-400 border-b border-slate-100">
                                <tr>
                                    <th class="px-4 py-4 font-semibold pb-4 text-center">#</th>
                                    <th class="px-4 py-4 font-semibold pb-4">{{ __('messages.sender_info') }}</th>
                                    <th class="px-4 py-4 font-semibold pb-4">{{ __('messages.recipient_info') }}</th>
                                    <th class="px-4 py-4 font-semibold pb-4">{{ __('messages.amount') }}</th>
                                    <th class="px-4 py-4 font-semibold pb-4">{{ __('messages.request_date') }}</th>
                                    <th class="px-4 py-4 font-semibold pb-4 text-center">{{ __('messages.actions') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($incomingRequests as $req)
                                    <tr class="border-b border-slate-50 hover:bg-slate-50/50 transition-colors group">
                                        <td class="px-4 py-4 text-center">
                                            <span
                                                class="text-xs font-bold text-slate-400">{{ $incomingRequests->firstItem() + $loop->index }}</span>
                                        </td>
                                        <td class="px-4 py-4">
                                            <div class="flex items-center">
                                                <div
                                                    class="w-10 h-10 rounded-full bg-slate-100 text-slate-500 flex items-center justify-center font-bold text-xs ml-3 group-hover:bg-primary-50 group-hover:text-primary-600 transition">
                                                    {{ mb_substr($req->user->name, 0, 2) }}
                                                </div>
                                                <div>
                                                    <div class="font-bold text-slate-800">{{ $req->user->name }}</div>
                                                    <div class="text-xs text-slate-400 mt-0.5">{{ $req->sender_phone }}</div>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="px-4 py-4">
                                            <div class="font-bold text-slate-800">{{ $req->recipient_name }}</div>
                                            <div class="text-xs text-slate-400 mt-0.5">{{ $req->recipient_phone }}</div>
                                        </td>
                                        <td class="px-4 py-4 font-black text-slate-800">
                                            {{ number_format((float) $req->amount, 2) }} <span
                                                class="text-xs text-slate-400 font-bold ml-1">{{ $req->currency }}</span>
                                        </td>
                                        <td class="px-4 py-4">
                                            <div class="flex flex-col items-start gap-1">
                                                <div
                                                    class="text-xs font-bold text-slate-500 bg-slate-100 inline-block px-2.5 py-1 rounded-lg">
                                                    {{ $req->created_at->format('M d, Y') }}
                                                </div>
                                                @if($req->status === 'received')
                                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-600 border border-emerald-100">
                                                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 ml-1"></span> مقبولة
                                                    </span>
                                                @elseif($req->status === 'rejected')
                                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-50 text-rose-600 border border-rose-100">
                                                        <span class="w-1.5 h-1.5 rounded-full bg-rose-500 ml-1"></span> مرفوضة
                                                    </span>
                                                @else
                                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-50 text-amber-600 border border-amber-100">
                                                        <span class="w-1.5 h-1.5 rounded-full bg-amber-500 ml-1 animate-pulse"></span> قيد الانتظار
                                                    </span>
                                                @endif
                                            </div>
                                        </td>
                                        <td class="px-4 py-4 text-center">
                                            <div class="flex flex-col gap-2 w-full max-w-[120px] mx-auto">
                                                @if($req->status === 'pending' || $req->status === 'new')
                                                    <button wire:click="payTransfer({{ $req->id }})" wire:loading.attr="disabled"
                                                        class="w-full px-4 py-2 bg-emerald-50 hover:bg-emerald-500 text-emerald-600 hover:text-white rounded-xl text-xs font-bold transition disabled:opacity-75 disabled:cursor-wait flex items-center justify-center">
                                                        <span wire:loading.remove
                                                            wire:target="payTransfer({{ $req->id }})">{{ __('messages.receipt') }}</span>
                                                        <span wire:loading wire:target="payTransfer({{ $req->id }})"
                                                            class="flex items-center">
                                                            <svg class="animate-spin ml-1 h-4 w-4"
                                                                xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                                                <circle class="opacity-25" cx="12" cy="12" r="10"
                                                                    stroke="currentColor" stroke-width="4"></circle>
                                                                <path class="opacity-75" fill="currentColor"
                                                                    d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z">
                                                                </path>
                                                            </svg>
                                                            يُحمل...
                                                        </span>
                                                    </button>
                                                @else
                                                    <button wire:click="viewReceipt({{ $req->id }})" wire:loading.attr="disabled"
                                                        class="w-full px-3 py-1.5 bg-purple-50 hover:bg-purple-500 text-purple-600 hover:text-white rounded-xl text-xs font-bold transition flex items-center justify-center">
                                                        <span wire:loading.remove wire:target="viewReceipt({{ $req->id }})">{{ __('messages.status_notification') }}</span>
                                                        <span wire:loading wire:target="viewReceipt({{ $req->id }})" class="flex items-center">
                                                            <svg class="animate-spin ml-1 h-3 w-3 text-white" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>
                                                            يُحمل...
                                                        </span>
                                                    </button>
                                                @endif
                                                @if($req->status !== 'rejected')
                                                    <button x-on:click="rejectId = {{ $req->id }}; rejectModal = true"
                                                        class="w-full px-4 py-2 bg-rose-50 hover:bg-rose-500 text-rose-600 hover:text-white rounded-xl text-xs font-bold transition flex items-center justify-center">
                                                        {{ __('messages.reject') }}
                                                    </button>
                                                @endif
                                            </div>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="5" class="px-4 py-12 text-center text-slate-400 text-sm font-bold">
                                            <svg class="w-12 h-12 mx-auto mb-3 text-slate-200" fill="none" stroke="currentColor"
                                                viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                    d="M20 13V6a2 2 0 00-2-2H6a2 2 0 00-2 2v7m16 0v5a2 2 0 01-2 2H6a2 2 0 01-2-2v-5m16 0h-2.586a1 1 0 00-.707.293l-2.414 2.414a1 1 0 01-.707.293h-3.172a1 1 0 01-.707-.293l-2.414-2.414A1 1 0 006.586 13H4">
                                                </path>
                                            </svg>
                                            {{ __('messages.no_pending_requests') }}
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    @if($incomingRequests->hasPages())
                        <div class="p-4 border-t border-slate-50 bg-slate-50/30">
                            {{ $incomingRequests->links('livewire::tailwind', data: ['scrollTo' => false]) }}
                        </div>
                    @endif
                </div>
            @endif

            @if ($activeTab === 'deposit_requests')
                <!-- Deposit Requests Tab -->
                <div class="animate-fade-in-up">
                    <livewire:admin.deposit-requests />
                </div>
            @endif

            @if ($activeTab === 'balance_management')
                <!-- Balance Management Tab -->
                <div class="animate-fade-in-up">
                    <livewire:admin.balance-management />
                </div>
            @endif

            @if ($activeTab === 'payments_log')
                <!-- Payments Log Tab -->
                <div class="animate-fade-in-up">
                    <livewire:admin.payments-log />
                </div>
            @endif

            @if ($activeTab === 'bill_payments')
                <!-- Bill Payments Tab -->
                <div class="animate-fade-in-up">
                    <livewire:admin.bill-payments-dashboard />
                </div>
            @endif

            @if ($activeTab === 'api_settings')
                <!-- API Settings Tab -->
                <div class="animate-fade-in-up">
                    <livewire:admin.api-settings />
                </div>
            @endif

            <!-- TAB 2: New Manual Transfer (Redesigned Exchange Screen) -->
            @if ($activeTab === 'new_transfer')
                <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                    <!-- Right Side: Transfer Form (2/3 width) -->
                    <div class="lg:col-span-2 space-y-6">
                        <div
                            class="bg-white rounded-[28px] shadow-soft border border-slate-50 p-8 relative overflow-hidden">
                            <!-- Decorative subtle gradient at top right -->
                            <div
                                class="absolute top-0 right-0 w-40 h-40 bg-gradient-to-bl from-primary-50 to-transparent rounded-bl-full -z-0 opacity-50">
                            </div>

                            <h3 class="text-xl font-bold text-slate-800 mb-8 flex items-center relative">
                                <div class="w-10 h-10 rounded-xl bg-primary-50 flex items-center justify-center mr-3 ml-3">
                                    <svg class="w-5 h-5 text-primary-600" fill="none" stroke="currentColor"
                                        viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M12 6v6m0 0v6m0-6h6m-6 0H6"></path>
                                    </svg>
                                </div>
                                {{ __('messages.register_btn') }} {{ __('messages.new_transfer_menu') }}
                            </h3>

                            @if (session()->has('transfer_success'))
                                <div
                                    class="mb-8 p-4 bg-emerald-50 text-emerald-800 font-bold rounded-2xl flex items-center relative">
                                    <svg class="w-5 h-5 ml-2 text-emerald-500" fill="none" stroke="currentColor"
                                        viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M5 13l4 4L19 7"></path>
                                    </svg>
                                    {{ session('transfer_success') }}
                                </div>
                            @endif

                            <form x-data="{ confirming: false }" @submit.prevent="confirming = true"
                                class="space-y-6 relative">
                                <!-- Structured Fields like the image -->
                                <div class="bg-slate-50/50 p-6 rounded-[24px] space-y-5">
                                    <!-- Row 1: Recipient Name & Phone -->
                                    <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                                        <div>
                                            <label
                                                class="block text-sm font-bold text-slate-500 mb-2 uppercase tracking-wider">{{ __('messages.recipient_name') }}</label>
                                            <input wire:model="recipient_name" type="text"
                                                class="w-full bg-white border-none text-slate-800 font-bold rounded-xl focus:ring-2 focus:ring-primary-500 px-4 py-3.5 shadow-sm transition"
                                                required placeholder="{{ __('messages.full_name') }}">
                                            @error('recipient_name') <span
                                                class="text-xs text-rose-500 font-bold mt-1 block">{{ $message }}</span>
                                            @enderror
                                        </div>
                                        <div>
                                            <label
                                                class="block text-sm font-bold text-slate-500 mb-2 uppercase tracking-wider">{{ __('messages.recipient_phone') }}</label>
                                            <x-recipient-phone-input required
                                                class="w-full bg-white border-none text-slate-800 font-bold rounded-xl focus:ring-2 focus:ring-primary-500 px-4 py-3.5 shadow-sm transition" />
                                            @error('recipient_phone') <span
                                                class="text-xs text-rose-500 font-bold mt-1 block">{{ $message }}</span>
                                            @enderror
                                        </div>
                                    </div>

                                    <!-- Row 2: Destination & Notes -->
                                    <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                                        <div>
                                            <label
                                                class="block text-sm font-bold text-slate-500 mb-2 uppercase tracking-wider">{{ __('messages.destination') }}</label>
                                            <select wire:model="destination"
                                                class="w-full bg-white border-none text-slate-800 font-bold rounded-xl focus:ring-2 focus:ring-primary-500 pr-4 pl-10 py-3.5 shadow-sm transition bg-left"
                                                required>
                                                <option value="{{ __('messages.all_governorates_vodafone') }}">
                                                    {{ __('messages.all_governorates_vodafone') }}</option>
                                            </select>
                                            @error('destination') <span
                                                class="text-xs text-rose-500 font-bold mt-1 block">{{ $message }}</span>
                                            @enderror
                                        </div>
                                    </div>

                                    <!-- Row 3: Currency, Amount & Wages -->
                                    <div class="grid grid-cols-1 md:grid-cols-4 gap-5 pt-2 items-end">
                                        <div>
                                            <label
                                                class="block text-sm font-bold text-slate-500 mb-2 uppercase tracking-wider">العملة</label>
                                            <select wire:model.live="source_currency"
                                                class="w-full bg-white border-none text-slate-800 font-bold rounded-xl focus:ring-2 focus:ring-primary-500 pr-4 pl-10 py-3 shadow-sm transition bg-left"
                                                required>
                                                <option value="TRY">{{ __('messages.try_lira') }}</option>
                                                <option value="USD">{{ __('messages.usd_dollar') }}</option>
                                                <option value="EUR">{{ __('messages.eur_euro') }}</option>
                                            </select>
                                        </div>
                                        <div x-data="{
                                            formatted: '',
                                            formatNumber(val) {
                                                if (!val && val !== 0 && val !== '0') return '';
                                                let str = val.toString().replace(/[^0-9.]/g, '');
                                                let parts = str.split('.');
                                                let intPart = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, ',');
                                                return parts.length > 1 ? intPart + '.' + parts[1] : intPart;
                                            }
                                        }" x-init="
                                            formatted = formatNumber($wire.amount);
                                            $watch('$wire.amount', val => { if(document.activeElement !== $refs.input) formatted = formatNumber(val); });
                                        ">
                                            <label class="block text-sm font-bold text-slate-500 mb-2 uppercase tracking-wider">{{ __('messages.amount') }} {{ __('messages.required_to_transfer') }}</label>
                                            <input x-ref="hidden" type="hidden" wire:model.live.debounce.500ms="amount">
                                            <input x-ref="input" type="text" inputmode="decimal" x-model="formatted"
                                                @input="
                                                    let val = $event.target.value.replace(/[^0-9.]/g, '');
                                                    let parts = val.split('.');
                                                    if (parts.length > 2) parts = [parts[0], parts.slice(1).join('')];
                                                    val = parts.join('.');
                                                    $refs.hidden.value = val;
                                                    $refs.hidden.dispatchEvent(new Event('input', { bubbles: true }));
                                                    let displayInt = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, ',');
                                                    formatted = parts.length > 1 ? displayInt + '.' + parts[1] : displayInt;
                                                "
                                                class="w-full bg-white border-none text-primary-600 font-black text-xl rounded-xl focus:ring-2 focus:ring-primary-500 px-4 py-3 shadow-sm transition"
                                                required>
                                            @error('amount') <span class="text-xs text-rose-500 font-bold mt-1 block">{{ $message }}</span> @enderror
                                        </div>
                                        <div x-data="{
                                            formatted: '',
                                            formatNumber(val) {
                                                if (!val && val !== 0 && val !== '0') return '';
                                                let str = val.toString().replace(/[^0-9.]/g, '');
                                                let parts = str.split('.');
                                                let intPart = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, ',');
                                                return parts.length > 1 ? intPart + '.' + parts[1] : intPart;
                                            }
                                        }" x-init="
                                            formatted = formatNumber($wire.received_amount);
                                            $watch('$wire.received_amount', val => { if(document.activeElement !== $refs.input) formatted = formatNumber(val); });
                                        ">
                                            <label class="block text-sm font-bold text-slate-500 mb-2 uppercase tracking-wider">{{ __('messages.received_amount_in_egp') }}</label>
                                            <input x-ref="hidden" type="hidden" wire:model.live.debounce.500ms="received_amount">
                                            <input x-ref="input" type="text" inputmode="decimal" x-model="formatted"
                                                @input="
                                                    let val = $event.target.value.replace(/[^0-9.]/g, '');
                                                    let parts = val.split('.');
                                                    if (parts.length > 2) parts = [parts[0], parts.slice(1).join('')];
                                                    val = parts.join('.');
                                                    $refs.hidden.value = val;
                                                    $refs.hidden.dispatchEvent(new Event('input', { bubbles: true }));
                                                    let displayInt = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, ',');
                                                    formatted = parts.length > 1 ? displayInt + '.' + parts[1] : displayInt;
                                                "
                                                class="w-full bg-white border-none text-emerald-600 font-black text-xl rounded-xl focus:ring-2 focus:ring-emerald-500 px-4 py-3 shadow-sm transition"
                                                required>
                                            @error('received_amount') <span class="text-xs text-rose-500 font-bold mt-1 block">{{ $message }}</span> @enderror
                                        </div>
                                        <div>
                                            <label class="block text-sm font-bold text-slate-500 mb-2 uppercase tracking-wider">
                                                {{ __('messages.fees') }} ({{ $source_currency }})
                                                @if($enableAutomatedCommissions)
                                                    <span class="text-emerald-500 text-[10px] mr-1">({{ __('messages.automated') }})</span>
                                                @endif
                                            </label>
                                            <input wire:model.live="manual_fee" type="number" step="0.01" 
                                                class="w-full border-none font-black text-xl rounded-xl focus:ring-2 focus:ring-primary-500 px-4 py-3 shadow-sm transition {{ $enableAutomatedCommissions ? 'bg-slate-100 text-slate-400 cursor-not-allowed' : 'bg-white text-rose-600' }}" 
                                                @if($enableAutomatedCommissions) disabled @endif
                                                placeholder="{{ $enableAutomatedCommissions ? __('messages.automatic_by_tiers') : __('messages.enter_fees_value') }}"
                                                oninput="this.value = this.value.replace(/[^0-9.]/g, '')">
                                            @error('manual_fee') <span class="text-xs text-rose-500 font-bold mt-1 block">{{ $message }}</span> @enderror
                                        </div>
                                    </div>
                                </div>

                                <!-- Summary Box / Calculations -->
                                <div class="bg-gradient-to-br from-primary-50 to-rose-50 border border-primary-100/50 rounded-[24px] p-6 shadow-sm relative overflow-hidden mt-6">
                                    <div class="absolute -right-4 -top-4 w-20 h-20 rounded-full bg-white/40 blur-xl"></div>

                                    <div class="space-y-4 relative z-10">
                                        <h4 class="text-[11px] font-bold text-primary-500 uppercase tracking-widest border-b border-primary-200/50 pb-2 mb-2">
                                            {{ __('messages.estimated_calculation_details', ['default' => 'تفاصيل الحسبة التقديرية']) }}
                                        </h4>

                                        <div class="flex justify-between items-center text-sm">
                                            <span class="text-slate-500 font-bold">{{ __('messages.exchange_rate_label', ['default' => 'سعر الصرف المعتمد']) }}</span>
                                            <span class="font-black text-slate-800">{{ number_format($exchange_rate, 4) }}</span>
                                        </div>

                                        <div class="flex justify-between items-center text-sm pt-3 border-t border-primary-200/50">
                                            <span class="text-slate-500 font-bold">{{ __('messages.fees') }} {{ __('messages.and_separator') }} {{ __('messages.commission_label') }}</span>
                                            <span class="font-black text-rose-500">{{ number_format($commission, 2) }} {{ $source_currency }}</span>
                                        </div>
                                    </div>

                                    <div class="pt-6 relative z-10">
                                        <div class="flex justify-between items-center mb-4">
                                            <span class="text-xs font-bold text-slate-500 uppercase tracking-widest">{{ __('messages.total_to_collect', ['default' => 'إجمالي المطلوب تحصيله']) }}</span>
                                            <span class="font-black text-slate-800 text-2xl">{{ number_format($total_to_pay, 2) }} <span class="text-sm text-slate-500">{{ $source_currency }}</span></span>
                                        </div>

                                        @php
                                            $user = auth()->user();
                                            $isAdmin = $user->hasRole('Super Admin') || $user->role === 'admin';
                                            $availableCredit = $user->has_unlimited_balance ? PHP_FLOAT_MAX : ($user->balance + $user->balance_limit);
                                            $cannotAfford = !$isAdmin && ($total_to_pay > $availableCredit);
                                        @endphp

                                        @unless($isAdmin)
                                            <div class="flex justify-between items-center mb-6 p-3 rounded-xl {{ $cannotAfford ? 'bg-rose-100 text-rose-700' : 'bg-emerald-50 text-emerald-700' }}">
                                                <span class="text-sm font-bold">{{ __('messages.available_for_transfer_with_limit', ['default' => 'المتاح للتحويل (مع السقف):']) }}</span>
                                                <span class="font-black text-lg">
                                                    @if($user->has_unlimited_balance)
                                                        {{ __('messages.unlimited', ['default' => 'مفتوح']) }}
                                                    @else
                                                        {{ number_format($availableCredit, 2) }} <span class="text-xs">TRY</span>
                                                    @endif
                                                </span>
                                            </div>
                                        @endunless

                                        <!-- Submit Action -->
                                        <button type="button" @unless($cannotAfford) @click="confirming = true" @endunless @if($cannotAfford) disabled @endif class="w-full py-4 bg-gradient-to-r from-primary-600 to-rose-600 hover:from-primary-700 hover:to-rose-700 text-white rounded-xl font-black text-lg shadow-soft transition-transform hover:-translate-y-1 flex justify-center items-center disabled:opacity-50 disabled:cursor-not-allowed disabled:transform-none">
                                            <span class="flex items-center">
                                                <svg class="w-5 h-5 ml-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"></path></svg>
                                                {{ __('messages.approve_and_send') }}
                                            </span>
                                        </button>
                                    </div>
                                </div>

                                <!-- Alpine Confirmation Modal -->
                                <div x-show="confirming" style="display: none;" class="fixed inset-0 z-[100] flex items-center justify-center bg-black/50 backdrop-blur-sm" x-transition.opacity>
                                    <div @click.away="confirming = false" class="bg-white rounded-[24px] p-8 max-w-md w-full mx-4 shadow-2xl transform transition-all" x-transition>
                                        <div class="flex items-center justify-center w-16 h-16 rounded-full bg-orange-100 text-orange-500 mx-auto mb-6">
                                            <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path></svg>
                                        </div>
                                        <h3 class="text-2xl font-black text-center text-slate-800 mb-2">تأكيد الاعتماد والإرسال</h3>
                                        <p class="text-slate-500 text-center font-bold mb-8 leading-relaxed">
                                            هل تأكدت من صحة بيانات المستلم والمبالغ المحسوبة؟ سيتم تسجيل الحوالة وإرسال إشعار للمستلم فوراً.
                                        </p>
                                        <div class="flex space-x-4 space-x-reverse">
                                            <button type="button" @click="$wire.submitManualTransfer(); confirming = false;" class="flex-1 px-6 py-3 bg-gradient-to-r from-primary-600 to-rose-600 text-white rounded-xl font-black text-lg shadow-soft hover:shadow-lg transition-all hover:-translate-y-0.5 relative flex justify-center items-center">
                                                <span wire:loading.remove wire:target="submitManualTransfer">تأكيد واعتماد</span>
                                                <span wire:loading wire:target="submitManualTransfer">
                                                    <svg class="animate-spin h-5 w-5 text-white" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>
                                                </span>
                                            </button>
                                            <button type="button" @click="confirming = false" class="flex-1 px-6 py-3 bg-slate-100 text-slate-600 rounded-xl font-bold text-lg hover:bg-slate-200 transition-colors">
                                                مراجعة البيانات
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>

                    <!-- Left Side: Exchange Rates Table (1/3 width) -->
                    <div class="lg:col-span-1 space-y-6">
                        <div class="bg-white rounded-[28px] shadow-soft border border-slate-50 overflow-hidden relative">
                            <div class="bg-slate-50 px-6 py-5 flex items-center justify-between">
                                <h3 class="font-bold text-slate-800">{{ __('messages.live_rates') }}</h3>
                                <div class="flex items-center">
                                    <span class="relative flex h-3 w-3 mr-2">
                                      <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-emerald-400 opacity-75"></span>
                                      <span class="relative inline-flex rounded-full h-3 w-3 bg-emerald-500"></span>
                                    </span>
                                </div>
                            </div>
                            <div class="p-0 overflow-x-auto">
                                <table class="w-full text-sm text-center">
                                    <thead class="text-xs text-slate-400 uppercase tracking-wider">
                                        <tr>
                                            <th class="py-3 px-4 font-semibold">{{ __('messages.currency_label') }}</th>
                                            <th class="py-3 px-4 font-semibold">{{ __('messages.against_egp') }}</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach($exchangeRates->where('to_currency', 'EGP') as $rate)
                                            <tr class="border-t border-slate-50 hover:bg-slate-50 transition-colors">
                                                <td class="py-4 px-4 font-bold text-slate-800 flex items-center justify-center">
                                                    @if($rate->from_currency == 'TRY') <div class="w-6 h-6 rounded-full bg-orange-100 text-orange-600 flex items-center justify-center text-[10px] ml-2">TR</div> @endif
                                                    @if($rate->from_currency == 'USD') <div class="w-6 h-6 rounded-full bg-emerald-100 text-emerald-600 flex items-center justify-center text-[10px] ml-2">US</div> @endif
                                                    @if($rate->from_currency == 'EUR') <div class="w-6 h-6 rounded-full bg-blue-100 text-blue-600 flex items-center justify-center text-[10px] ml-2">EU</div> @endif
                                                    <span dir="ltr">{{ $rate->from_currency }}</span>
                                                </td>
                                                <td class="py-4 px-4 font-black text-primary-600 text-lg">{{ number_format($rate->rate, 2) }}</td>
                                            </tr>
                                        @endforeach
                                        @if($exchangeRates->where('to_currency', 'EGP')->isEmpty())
                                            <tr>
                                                <td colspan="2" class="py-8 text-slate-400 text-xs font-bold">{{ __('messages.no_recorded_rates') }}</td>
                                            </tr>
                                        @endif
                                    </tbody>
                                </table>
                            </div>
                            <div class="bg-slate-50 p-4 text-center border-t border-slate-100">
                                @if (session()->has('rate_success'))
                                    <div class="mb-3 text-xs font-bold text-emerald-600 bg-emerald-50 rounded-lg p-2">
                                        {{ session('rate_success') }}
                                    </div>
                                @endif
                                <button wire:click="syncExchangeRates" class="text-xs font-bold text-slate-500 hover:text-primary-600 transition flex items-center justify-center mx-auto" wire:loading.attr="disabled">
                                    <span wire:loading.remove wire:target="syncExchangeRates" class="flex items-center">
                                        <svg class="w-4 h-4 ml-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"></path></svg>
                                        {{ __('messages.update_from_global_market') }}
                                    </span>
                                    <span wire:loading wire:target="syncExchangeRates" class="flex items-center text-primary-600">
                                        <svg class="animate-spin -ml-1 mr-2 h-4 w-4 text-primary-600" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>
                                        {{ __('messages.updating') }}
                                    </span>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            @endif

        <!-- TAB 3: Transfer Ledger (دفتر الحوالات) -->
        @if ($activeTab === 'ledger')
            <div class="bg-white rounded-[28px] shadow-soft border border-slate-50 overflow-hidden">
                <div class="p-8 border-b border-slate-50 flex flex-col md:flex-row justify-between items-center gap-4">
                    <div>
                        <h3 class="text-xl font-bold text-slate-800">{{ __('messages.ledger_title') }}</h3>
                        <p class="text-xs text-slate-400 mt-1">{{ __('messages.all_transfers_desc') }}</p>
                    </div>

                    <div class="flex flex-col lg:flex-row gap-3 w-full lg:w-auto mt-4 md:mt-0">
                        <div class="relative w-full lg:w-auto">
                            <input wire:model.live="searchQuery" type="text" placeholder="{{ __('messages.search_placeholder') }}" class="bg-slate-50 border-none text-sm font-bold text-slate-600 rounded-xl px-4 py-3 w-full lg:w-48 focus:ring-2 focus:ring-primary-500 transition pl-10">
                            <svg class="w-4 h-4 text-slate-400 absolute top-3.5 left-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path></svg>
                        </div>

                        <select wire:model.live="ledgerCurrencyFilter" class="bg-slate-50 border-none text-sm font-bold text-slate-600 rounded-xl px-4 py-3 focus:ring-2 focus:ring-primary-500 transition cursor-pointer w-full lg:w-auto">
                            <option value="all">{{ __('messages.all_currencies') }}</option>
                            <option value="TRY">{{ __('messages.turkish_lira') }}</option>
                            <option value="USD">{{ __('messages.us_dollar') }}</option>
                            <option value="EUR">{{ __('messages.euro') }}</option>
                        </select>

                        <select wire:model.live="ledgerDateFilter" class="bg-slate-50 border-none text-sm font-bold text-slate-600 rounded-xl px-4 py-3 focus:ring-2 focus:ring-primary-500 transition cursor-pointer w-full lg:w-auto">
                            <option value="all">{{ __('messages.all_times') }}</option>
                            <option value="today">{{ __('messages.today') }}</option>
                            <option value="this_week">{{ __('messages.this_week') }}</option>
                            <option value="this_month">{{ __('messages.this_month') }}</option>
                        </select>

                        <select wire:model.live="ledgerStatusFilter" class="bg-slate-50 border-none text-sm font-bold text-slate-600 rounded-xl px-4 py-3 focus:ring-2 focus:ring-primary-500 transition cursor-pointer w-full lg:w-auto">
                            <option value="all">{{ __('messages.all_statuses') }}</option>
                            <option value="pending">{{ __('messages.status_pending') }}</option>
                            <option value="paid">{{ __('messages.status_paid') }}</option>
                            <option value="cancelled">{{ __('messages.status_cancelled') }}</option>
                        </select>
                    </div>
                </div>

                @if (session()->has('ledger_success'))
                    <div class="m-8 mb-0 p-4 bg-emerald-50 text-emerald-800 font-bold rounded-2xl flex items-center">
                        <svg class="w-5 h-5 ml-2 text-emerald-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
                        {{ session('ledger_success') }}
                    </div>
                @endif

                <div class="p-0 mt-4 overflow-x-auto">
                    <table class="w-full text-sm text-right">
                        <thead class="text-[11px] text-slate-400 uppercase tracking-wider bg-slate-50/50">
                            <tr>
                                <th class="px-4 py-4 font-bold text-center">#</th>
                                <th class="px-4 py-4 font-bold text-center">{{ __('messages.number') }}</th>
                                <th class="px-4 py-4 font-bold text-center">المنشئ / الحساب</th>
                                <th class="px-4 py-4 font-bold text-center">{{ __('messages.recipient') }}</th>
                                <th class="px-4 py-4 font-bold text-center">{{ __('messages.recipient_phone_number') }}</th>
                                <th class="px-4 py-4 font-bold text-center">{{ __('messages.amount') }}</th>
                                <th class="px-4 py-4 font-bold text-center">{{ __('messages.commission_label') }}</th>
                                <th class="px-4 py-4 font-bold text-center">{{ __('messages.transfer_date') }}</th>
                                <th class="px-4 py-4 font-bold text-center">{{ __('messages.status') }}</th>
                                <th class="px-4 py-4 font-bold text-center">{{ __('messages.receipt_date') }}</th>
                                <th class="px-4 py-4 font-bold text-center">الإجراءات</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($transfers as $tr)
                                <tr class="border-b border-slate-50 hover:bg-slate-50/50 transition-colors group">
                                    <td class="px-4 py-5 text-center">
                                        <span class="text-xs font-bold text-slate-400">{{ $transfers->firstItem() + $loop->index }}</span>
                                    </td>
                                    <td class="px-4 py-5 text-center">
                                        <div class="flex flex-col items-center justify-center">
                                            <div class="font-black text-slate-800 font-mono tracking-tight">{{ $tr->transfer_number }}</div>
                                            <div class="text-[10px] text-primary-600 font-bold mt-1 bg-primary-50 px-2 py-0.5 rounded inline-block uppercase tracking-widest">{{ __('messages.code_label') }} {{ $tr->secret_code }}</div>
                                        </div>
                                    </td>
                                    <td class="px-4 py-5 text-center">
                                        <div class="text-sm font-bold text-slate-800">{{ $tr->user ? $tr->user->name : 'غير معروف' }}</div>
                                        @if($tr->user)
                                            <div class="text-[10px] text-slate-500 font-bold mt-0.5">
                                                {{ $tr->user->hasRole('Agent') ? 'وكيل' : ($tr->user->hasRole('Customer') ? 'زبون' : 'إدارة') }}
                                            </div>
                                        @endif
                                    </td>
                                    <td class="px-4 py-5 text-center">
                                        <div class="text-sm font-bold text-slate-800">{{ $tr->recipient_name }}</div>
                                    </td>
                                    <td class="px-4 py-5 text-center">
                                        <div class="text-[11px] font-bold text-slate-600" dir="ltr">{{ $tr->recipient_phone }}</div>
                                    </td>
                                    <td class="px-4 py-5 text-center">
                                        <div class="text-sm font-black text-slate-800 flex items-center justify-center">
                                            {{ number_format((float) $tr->amount, 2) }} 
                                            <span class="mr-1">
                                                @if($tr->currency == 'TRY') 🇹🇷 @elseif($tr->currency == 'USD') 🇺🇸 @elseif($tr->currency == 'EUR') 🇪🇺 @endif
                                            </span>
                                        </div>
                                        <div class="text-[11px] text-emerald-600 font-bold mt-1 bg-emerald-50 px-2 py-0.5 rounded inline-block">{{ __('messages.net_label') }} {{ number_format((float) $tr->received_amount, 2) }} 🇪🇬</div>
                                    </td>
                                    <td class="px-4 py-5 text-center">
                                        <div class="text-sm font-bold text-rose-600 flex items-center justify-center">
                                            {{ number_format((float) $tr->commission, 0) }} 
                                            <span class="mr-1">
                                                @if($tr->currency == 'TRY') 🇹🇷 @elseif($tr->currency == 'USD') 🇺🇸 @elseif($tr->currency == 'EUR') 🇪🇺 @endif
                                            </span>
                                        </div>
                                    </td>
                                    <td class="px-4 py-5 text-xs text-center">
                                        <div class="font-bold text-slate-600">{{ $tr->created_at->format('Y-m-d') }}</div>
                                        <div class="text-slate-400 mt-0.5">{{ $tr->created_at->format('H:i:s') }}</div>
                                    </td>
                                    <td class="px-4 py-5 text-center">
                                        @if($tr->status === 'received')
                                            <span class="inline-flex items-center px-3 py-1 rounded-sm text-[10px] font-bold bg-emerald-600 text-white shadow">
                                                {{ __('messages.status_received') }}
                                            </span>
                                        @elseif($tr->status === 'cancelled' || $tr->status === 'rejected')
                                            <span class="inline-flex items-center px-3 py-1 rounded-sm text-[10px] font-bold bg-rose-600 text-white shadow">
                                                {{ $tr->status === 'rejected' ? 'مرفوضة' : __('messages.status_cancelled') }}
                                            </span>
                                            @if($tr->admin_notes)
                                                <div class="text-[10px] text-slate-500 font-bold mt-1 max-w-[120px] truncate mx-auto" title="{{ $tr->admin_notes }}">سبب: {{ $tr->admin_notes }}</div>
                                            @endif
                                        @else
                                            <span class="inline-flex items-center px-3 py-1 rounded-sm text-[10px] font-bold bg-amber-500 text-white shadow">
                                                {{ $tr->status === 'new' ? 'جديدة' : __('messages.status_pending') }}
                                            </span>
                                            @if($tr->undone_by)
                                                <div class="text-[9px] text-purple-600 font-bold mt-1.5 bg-purple-50 px-2 py-1 rounded-md text-center max-w-[120px] mx-auto border border-purple-100 leading-tight" title="تراجع التسليم: {{ $tr->undoneBy->name ?? 'مجهول' }}">
                                                    تراجع التسليم: <br>{{ $tr->undoneBy->name ?? 'مجهول' }}
                                                    <div class="text-purple-400 mt-0.5 text-[8px]">{{ \Carbon\Carbon::parse($tr->undone_at)->format('Y-m-d H:i') }}</div>
                                                </div>
                                            @endif
                                        @endif
                                    </td>
                                    <td class="px-4 py-5 text-xs text-center">
                                        @if($tr->delivered_at)
                                            <div class="font-bold text-slate-600">{{ \Carbon\Carbon::parse($tr->delivered_at)->format('Y-m-d') }}</div>
                                            <div class="text-slate-400 mt-0.5">{{ \Carbon\Carbon::parse($tr->delivered_at)->format('H:i:s') }}</div>
                                        @else
                                            <span class="text-slate-300">-</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-5 text-center">
                                        <div class="flex space-x-2 space-x-reverse justify-center flex-wrap gap-y-2">
                                            <button wire:click="viewReceipt({{ $tr->id }})" wire:loading.attr="disabled" class="px-2 py-1 bg-purple-400 hover:bg-purple-500 text-white rounded text-[10px] font-bold transition flex items-center disabled:opacity-75 disabled:cursor-wait">
                                                <span wire:loading.remove wire:target="viewReceipt({{ $tr->id }})" class="flex items-center">
                                                    <svg class="w-3 h-3 ml-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path></svg>
                                                    {{ __('messages.status_notification') }}
                                                </span>
                                                <span wire:loading wire:target="viewReceipt({{ $tr->id }})" class="flex items-center">
                                                    <svg class="animate-spin ml-1 h-3 w-3 text-white" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>
                                                    يُحمل...
                                                </span>
                                            </button>
                                            @if($tr->status === 'new' || $tr->status === 'pending')
                                                <button wire:click="payTransfer({{ $tr->id }})" wire:loading.attr="disabled" class="px-2 py-1 bg-amber-600 hover:bg-amber-700 text-white rounded text-[10px] font-bold transition flex items-center disabled:opacity-75 disabled:cursor-wait">
                                                    <span wire:loading.remove wire:target="payTransfer({{ $tr->id }})" class="flex items-center">
                                                        <svg class="w-3 h-3 ml-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                                                        {{ __('messages.receipt') }}
                                                    </span>
                                                    <span wire:loading wire:target="payTransfer({{ $tr->id }})" class="flex items-center">
                                                        <svg class="animate-spin ml-1 h-3 w-3 text-white" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>
                                                        يُحمل...
                                                    </span>
                                                </button>
                                            @endif
                                            @if($tr->status !== 'rejected' && $tr->status !== 'cancelled')
                                                <button x-on:click="rejectId = {{ $tr->id }}; rejectModal = true" class="px-2 py-1 bg-rose-600 hover:bg-rose-700 text-white rounded text-[10px] font-bold transition flex items-center">
                                                    <svg class="w-3 h-3 ml-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                                                    رفض
                                                </button>
                                            @endif
                                            @if($tr->status === 'received')
                                                <button x-on:click="
                                                    Swal.fire({
                                                        title: 'التراجع عن صرف الحوالة؟',
                                                        text: 'ستعود هذه الحوالة إلى قيد الانتظار ولن تُعتبر مصروفة بعد الآن وسيتم تسجيل تراجعك عنها.',
                                                        icon: 'warning',
                                                        showCancelButton: true,
                                                        confirmButtonColor: '#ef4444',
                                                        cancelButtonColor: '#64748b',
                                                        confirmButtonText: 'نعم، تراجع',
                                                        cancelButtonText: 'إلغاء'
                                                    }).then((result) => {
                                                        if (result.isConfirmed) {
                                                            $wire.undoTransfer({{ $tr->id }});
                                                        }
                                                    });
                                                " class="px-2 py-1 bg-purple-600 hover:bg-purple-700 text-white rounded text-[10px] font-bold transition flex items-center">
                                                    <svg class="w-3 h-3 ml-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h10a8 8 0 018 8v2M3 10l6 6m-6-6l6-6"></path></svg>
                                                    تراجع
                                                </button>
                                            @endif
                                            @if(auth()->user()->hasRole('Super Admin') || auth()->user()->role === 'admin')
                                                <button x-on:click="
                                                    Swal.fire({
                                                        title: 'هل أنت متأكد من الحذف؟',
                                                        text: 'سيتم إخفاء الحوالة ونقلها لسلة المهملات بشكل آمن (Soft Delete).',
                                                        icon: 'warning',
                                                        showCancelButton: true,
                                                        confirmButtonColor: '#ef4444',
                                                        cancelButtonColor: '#64748b',
                                                        confirmButtonText: 'نعم، احذفها',
                                                        cancelButtonText: 'إلغاء'
                                                    }).then((result) => {
                                                        if (result.isConfirmed) {
                                                            $wire.deleteTransfer({{ $tr->id }});
                                                        }
                                                    });
                                                " class="px-2 py-1 bg-slate-700 hover:bg-slate-900 text-white rounded text-[10px] font-bold transition flex items-center">
                                                    <svg class="w-3 h-3 ml-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg>
                                                    حذف
                                                </button>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="11" class="px-8 py-16 text-center text-slate-400 text-sm font-bold">
                                        <div class="w-20 h-20 bg-slate-50 rounded-full flex items-center justify-center mx-auto mb-4 border border-slate-100">
                                            <svg class="w-8 h-8 text-slate-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                                        </div>
                                        {{ __('messages.no_transfers_matching') }}
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                                @if($transfers->hasPages())
                                    <div class="p-6 border-t border-slate-50 bg-slate-50/30">
                                        {{ $transfers->links('livewire::tailwind', data: ['scrollTo' => false]) }}
                                    </div>
                                @endif
            </div>
        @endif

        <!-- TAB 4: Exchange Rates ({{ __('messages.exchange_rates_menu') }}) -->
        @if ($activeTab === 'rates')
            <x-card class="p-6">
                <div class="flex justify-between items-center border-b border-gray-50 pb-3 mb-6">
                    <h3 class="text-lg font-bold text-gray-800">{{ __('messages.manage_label') }}{{ __('messages.exchange_rates_menu') }}</h3>
                    <button wire:click="syncExchangeRates" wire:loading.attr="disabled" class="px-4 py-2 bg-primary-600 hover:bg-primary-700 text-white rounded-xl text-sm font-bold shadow-sm flex items-center transition disabled:opacity-50">
                        <svg wire:loading.remove wire:target="syncExchangeRates" class="w-4 h-4 ml-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"></path></svg>
                        <svg wire:loading wire:target="syncExchangeRates" class="animate-spin w-4 h-4 ml-2 text-white" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>
                        <span wire:loading.remove wire:target="syncExchangeRates">{{ __('messages.update_prices_now') }}</span>
                        <span wire:loading wire:target="syncExchangeRates">{{ __('messages.updating') }}</span>
                    </button>
                </div>

                @if (session()->has('rate_success'))
                    <div class="mb-4 p-3 bg-emerald-50 text-emerald-800 text-sm rounded-lg border border-emerald-100">
                        {{ session('rate_success') }}
                    </div>
                @endif
                @if (session()->has('rate_warning'))
                    <div class="mb-4 p-3 bg-amber-50 text-amber-900 text-sm font-bold rounded-lg border border-amber-200">
                        ⚠️ {{ session('rate_warning') }}
                    </div>
                @endif

                <div class="overflow-x-auto">
                    <table class="w-full text-sm text-right text-gray-500">
                        <thead class="text-xs text-gray-700 uppercase bg-white/50 backdrop-blur-sm border-b border-white/40">
                            <tr>
                                <th class="px-6 py-3">{{ __('messages.from_currency_header') }}</th>
                                <th class="px-6 py-3">{{ __('messages.to_currency_header') }}</th>
                                <th class="px-6 py-3">{{ __('messages.exchange_rate_label') }}{{ __('messages.current_label') }}</th>
                                <th class="px-6 py-3">آخر تحديث بواسطة</th>
                                <th class="px-6 py-3">وقت التحديث</th>
                                <th class="px-6 py-3 text-center">{{ __('messages.actions') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($exchangeRates as $rate)
                                <tr class="bg-white/30 border-b border-white/30 hover:bg-white/60 transition-colors">
                                    <td class="px-6 py-4 font-bold">{{ $rate->from_currency }}</td>
                                    <td class="px-6 py-4 font-bold">{{ $rate->to_currency }}</td>
                                    <td class="px-6 py-4">
                                        <input type="number" step="0.00001" wire:model="adjustedRates.{{ $rate->id }}" class="border-gray-300 focus:border-primary-500 focus:ring-primary-500 rounded-md shadow-sm text-sm font-bold w-32 py-1">
                                    </td>
                                    <td class="px-6 py-4">
                                        @if($rate->updated_by == 'تلقائي (نظام)')
                                            <span class="px-2 py-1 bg-emerald-100 text-emerald-800 rounded-md text-xs font-bold">{{ $rate->updated_by }}</span>
                                        @elseif($rate->updated_by)
                                            <span class="px-2 py-1 bg-blue-100 text-blue-800 rounded-md text-xs font-bold">{{ $rate->updated_by }}</span>
                                        @else
                                            <span class="text-gray-400 text-xs">--</span>
                                        @endif
                                    </td>
                                    <td class="px-6 py-4 text-xs font-semibold text-gray-500">
                                        {{ $rate->last_fetched_at ? $rate->last_fetched_at->format('Y-m-d H:i') : '--' }}
                                    </td>
                                    <td class="px-6 py-4 text-center">
                                        <button wire:click="updateRate({{ $rate->id }})" class="px-3 py-1 bg-primary-600 hover:bg-primary-700 text-white rounded-lg text-xs font-bold transition">
                                            {{ __('messages.save_new_rate') }}
                                        </button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-card>
        @endif

        <!-- TAB 5: User Management ({{ __('messages.manage_label') }}{{ __('messages.users_title') }}) -->
        @if ($activeTab === 'users')
            <livewire:admin.user-management />
        @endif

        {{-- «الوكالات»: wholesalers' own name, logo, WhatsApp and link --}}
        @if ($activeTab === 'agencies')
            @can('manage_users')
                <livewire:admin.agencies-manager />
            @endcan
        @endif

        {{-- «إرسال إشعار» --}}
        @if ($activeTab === 'push_broadcast')
            @role('Super Admin')
                <livewire:admin.push-broadcast />
            @endrole
        @endif

        {{-- «كروبات واتساب» --}}
        @if ($activeTab === 'whatsapp_groups')
            @role('Super Admin')
                <livewire:admin.whats-app-groups-settings />
            @endrole
        @endif

        <!-- TAB 6: Commission Management ({{ __('messages.commission_settings') }}) -->


        <!-- TAB 6: Role Management -->
        @if ($activeTab === 'role_settings')
            @can('manage_users')
                <livewire:admin.role-management />
            @else
                <div class="text-center p-12 text-slate-400 font-bold">عذراً، ليس لديك الصلاحية للوصول إلى هذه الصفحة.</div>
            @endcan
        @endif

        <!-- TAB: Transfer Commissions -->
        @if ($activeTab === 'transfer_commissions')
            @can('manage_commissions')
                <livewire:admin.transfer-commissions />
            @endcan
        @endif

        <!-- TAB: Billing Commissions -->
        @if ($activeTab === 'billing_commissions')
            @can('manage_commissions')
                <livewire:admin.billing-commissions />
            @endcan
        @endif

        <!-- TAB: Bill Payments History -->
        @if ($activeTab === 'bill_payments_history')
            <livewire:admin.bill-payments-history />
        @endif

        <!-- TAB: Company Logos -->
        @if ($activeTab === 'company_logos')
            <livewire:admin.company-logos-manager />
        @endif

        <!-- TABS: SIM / Internet packages -->
        @if ($activeTab === 'sim_buy')
            <div class="animate-fade-in-up">
                <livewire:sim.buy-package />
            </div>
        @endif

        @if ($activeTab === 'sim_orders')
            <div class="animate-fade-in-up">
                <livewire:sim.orders />
            </div>
        @endif

        @if ($activeTab === 'sim_packages')
            @can('manage_sims')
                <div class="animate-fade-in-up">
                    <livewire:sim.packages-manager />
                </div>
            @endcan
        @endif

        @if ($activeTab === 'sim_kontor')
            @can('manage_sims')
                <div class="animate-fade-in-up">
                    <livewire:sim.kontor-settings />
                </div>
            @endcan
        @endif

    <!-- REJECT REQUEST MODAL -->
    <div x-show="rejectModal" class="fixed inset-0 z-50 overflow-y-auto bg-gray-500/50 flex items-center justify-center p-4" x-cloak>
        <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-xl space-y-4">
            <h3 class="text-base font-bold text-gray-800">{{ __('messages.reject_reason_title') }}</h3>
            <textarea x-model="rejectNotes" class="w-full border-gray-300 rounded-lg text-sm" placeholder="{{ __('messages.write_reject_reason_placeholder') }}" rows="3"></textarea>
            <div class="flex justify-end space-x-2 space-x-reverse">
                <button x-on:click="rejectModal = false" class="px-4 py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-xl text-xs font-bold">{{ __('messages.cancel_btn') }}</button>
                <button x-on:click="
                    $wire.rejectRequest(rejectId, rejectNotes);
                    rejectModal = false;
                    rejectNotes = '';
                " wire:loading.attr="disabled" wire:target="rejectRequest" class="px-4 py-2 bg-rose-600 hover:bg-rose-700 text-white rounded-xl text-xs font-bold flex items-center justify-center disabled:opacity-75 disabled:cursor-wait">
                    <span wire:loading.remove wire:target="rejectRequest">{{ __('messages.confirm_reject_btn') }}</span>
                    <span wire:loading wire:target="rejectRequest" class="flex items-center">
                        <svg class="animate-spin ml-1 h-4 w-4 text-white" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>
                        يُحمل...
                    </span>
                </button>
            </div>
        </div>
    </div>


        </div>
    </main>
</div>
