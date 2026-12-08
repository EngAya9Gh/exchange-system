<x-app-layout>
    <!-- Custom Header -->
    <div class="bg-white shadow-sm border-b border-gray-100 py-4 px-6 mb-6">
        <div class="max-w-7xl mx-auto flex flex-col sm:flex-row justify-between items-start sm:items-center w-full gap-4 sm:gap-0" dir="{{ app()->getLocale() == 'ar' ? 'rtl' : 'ltr' }}">
            <div class="flex items-center gap-4">
                <x-brand-logo class="h-10" />
                <h2 class="font-black text-xl sm:text-2xl text-slate-800 leading-tight">
                    @if($systemContext === 'invoices')
                        {{ __('messages.bill_payments_system') ?? 'بوابة نظام الفواتير' }}
                    @elseif($systemContext === 'sims')
                        {{ __('messages.sim_packages_system') }}
                    @else
                        {{ __('messages.customer_portal') }}
                    @endif
                </h2>
            </div>
            <div class="flex flex-wrap justify-start sm:justify-end items-center gap-2 sm:gap-4 w-full sm:w-auto">
                <!-- Change System Button (an agency's users have the packages system only) -->
                @unless(auth()->user()->isAgencyMember())
                <a href="{{ route('apps') }}" class="flex items-center gap-2 px-3 py-2 bg-indigo-50 hover:bg-indigo-100 text-indigo-700 rounded-xl transition border border-indigo-100">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zM14 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z"></path></svg>
                    <span class="text-sm font-bold">
                        @if($systemContext === 'invoices')
                            {{ __('messages.transfer_system') ?? 'نظام الحوالات' }}
                        @elseif($systemContext === 'sims')
                            {{ __('messages.change_system') }}
                        @else
                            {{ __('messages.bill_payments_system') ?? 'نظام الفواتير' }}
                        @endif
                    </span>
                </a>
                @endunless

                @if($ownedAgency = auth()->user()->ownedAgency)
                    @php $agencyPending = \App\Models\DepositRequest::where('agency_id', $ownedAgency->id)->where('status', 'pending')->count(); @endphp
                    <a href="{{ route('agency.users', $agencyPending ? ['tab' => 'deposits'] : []) }}" class="relative flex items-center gap-2 px-3 py-2 bg-fuchsia-50 hover:bg-fuchsia-100 text-fuchsia-700 rounded-xl transition border border-fuchsia-100">
                        <span>🏷️</span><span class="text-sm font-bold">{{ __('messages.agency_panel') }}</span>
                        @unless($ownedAgency->is_active)
                            <span class="px-1.5 py-0.5 rounded-md bg-amber-100 text-amber-700 text-[10px] font-black">⏸️ {{ __('messages.agency_stopped_badge') }}</span>
                        @endunless
                        @if($agencyPending)
                            <span class="absolute -top-2 -end-2 min-w-[20px] h-5 px-1 rounded-full bg-rose-600 text-white text-[10px] font-black flex items-center justify-center" title="{{ __('messages.agency_tab_deposits') }}">{{ $agencyPending }}</span>
                        @endif
                    </a>
                @endif

                <!-- Language Switcher -->
                <div class="relative z-50" x-data="{ openLang: false }" @click.away="openLang = false">
                    <button @click="openLang = !openLang"
                        class="flex items-center gap-2 px-3 py-2 bg-slate-50 hover:bg-slate-100 text-slate-700 rounded-xl transition border border-slate-100">
                        @php
                            $currentLocale = app()->getLocale();
                            $flags = ['ar' => '🇸🇦', 'en' => '🇬🇧', 'tr' => '🇹🇷'];
                        @endphp
                        <span class="text-sm">{{ $flags[$currentLocale] ?? '🌐' }}</span>
                        <span class="text-xs font-bold uppercase">{{ $currentLocale }}</span>
                        <svg class="w-3 h-3 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M19 9l-7 7-7-7"></path>
                        </svg>
                    </button>

                    <div x-show="openLang" style="display: none;"
                        class="absolute left-0 mt-2 w-36 bg-white border border-slate-100 rounded-xl shadow-lg overflow-hidden py-1">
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

                <livewire:notification-dropdown />
                <a href="{{ route('profile') }}" title="{{ __('messages.profile' ?? 'الملف الشخصي') }}" class="text-sm font-bold text-gray-600 hover:text-primary-600 transition bg-slate-50 hover:bg-slate-100 px-4 py-2 rounded-xl flex items-center gap-2">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"></path></svg>
                    {{ auth()->user()->name }}
                </a>
                <livewire:logout-button />
            </div>
        </div>
    </div>

    <div class="py-12" dir="{{ app()->getLocale() == 'ar' ? 'rtl' : 'ltr' }}">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6" x-data="{ activeTab: '{{ match($systemContext) { 'invoices' => 'bill_payments', 'sims' => 'sim_buy', default => 'transfer' } }}' }"
            @sim-show-orders.window="activeTab = 'sim_history'">
            <x-view-only-banner />
            <!-- User Welcome Info -->
            <div class="bg-white rounded-[24px] shadow-soft border border-slate-50 p-6 sm:p-8 relative overflow-hidden flex flex-col sm:flex-row items-start sm:items-center justify-between gap-6 sm:gap-0 transition-transform hover:-translate-y-1">
                <div class="relative z-10">
                    <div class="flex items-center gap-2 mb-2">
                        <h3 class="text-xl sm:text-2xl font-black text-slate-800">{{ __('messages.welcome_name') }} {{ auth()->user()->name }}</h3>
                    </div>
                    <p class="text-slate-500 font-medium text-xs sm:text-sm leading-relaxed">
                        @if($systemContext === 'invoices')
                            {{ __('messages.bill_payments_portal_desc') ?? 'بوابة نظام الفواتير. يمكنك تسديد الفواتير ومتابعة حالة الدفعات مباشرة.' }}
                        @elseif($systemContext === 'sims')
                            {{ __('messages.sim_packages_portal_desc') }}
                        @else
                            {{ __('messages.customer_portal_desc') }}
                        @endif
                    </p>
                </div>
                
                <div class="relative z-10 flex flex-col items-start sm:items-end w-full sm:w-auto bg-slate-50 sm:bg-transparent p-4 sm:p-0 rounded-xl sm:rounded-none">
                    <livewire:customer.available-balance />
                </div>
                
                <!-- Decorative abstract elements -->
                <div class="absolute top-0 left-0 w-full h-full overflow-hidden pointer-events-none rounded-[24px] z-0">
                    <div class="absolute -left-10 -bottom-10 w-40 h-40 bg-primary-100/50 rounded-full blur-2xl"></div>
                    <div class="absolute top-10 left-40 w-20 h-20 bg-accent-100/50 rounded-full blur-xl"></div>
                </div>
            </div>

            <!-- Dashboard Tabs Navigation -->
            <div class="flex space-x-2 space-x-reverse overflow-x-auto pb-2 border-b border-gray-200">
                @if($systemContext === 'transfers')
                    <button @click="activeTab = 'transfer'" 
                            :class="activeTab === 'transfer' ? 'border-primary-600 text-primary-600 bg-primary-50' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300'"
                            class="whitespace-nowrap py-3 px-6 border-b-2 font-bold text-sm rounded-t-xl transition-all flex items-center gap-2">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"></path></svg>
                        {{ __('messages.new_transfer_tab') }}
                    </button>
                    <button @click="activeTab = 'history'" 
                            :class="activeTab === 'history' ? 'border-primary-600 text-primary-600 bg-primary-50' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300'"
                            class="whitespace-nowrap py-3 px-6 border-b-2 font-bold text-sm rounded-t-xl transition-all flex items-center gap-2">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01"></path></svg>
                        {{ __('messages.transfer_history_tab') }}
                    </button>
                @endif

                @if($systemContext === 'invoices')
                    <button @click="activeTab = 'bill_payments'" 
                            :class="activeTab === 'bill_payments' ? 'border-primary-600 text-primary-600 bg-primary-50' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300'"
                            class="whitespace-nowrap py-3 px-6 border-b-2 font-bold text-sm rounded-t-xl transition-all flex items-center gap-2">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"></path></svg>
                        {{ __('messages.query_pay_bill') }}
                    </button>
                    <button @click="activeTab = 'bill_history'" 
                            :class="activeTab === 'bill_history' ? 'border-primary-600 text-primary-600 bg-primary-50' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300'"
                            class="whitespace-nowrap py-3 px-6 border-b-2 font-bold text-sm rounded-t-xl transition-all flex items-center gap-2">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01"></path></svg>
                        {{ __('messages.bill_payments_history') }}
                    </button>
                @endif

                @if($systemContext === 'sims')
                    <button @click="activeTab = 'sim_buy'" 
                            :class="activeTab === 'sim_buy' ? 'border-primary-600 text-primary-600 bg-primary-50' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300'"
                            class="whitespace-nowrap py-3 px-6 border-b-2 font-bold text-sm rounded-t-xl transition-all flex items-center gap-2">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 3h6l4 4v12a2 2 0 01-2 2H8a2 2 0 01-2-2V5a2 2 0 012-2z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 11h6v6H9z"></path></svg>
                        {{ __('messages.sim_buy_package') }}
                    </button>
                    <button @click="activeTab = 'sim_history'" 
                            :class="activeTab === 'sim_history' ? 'border-primary-600 text-primary-600 bg-primary-50' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300'"
                            class="whitespace-nowrap py-3 px-6 border-b-2 font-bold text-sm rounded-t-xl transition-all flex items-center gap-2">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01"></path></svg>
                        {{ __('messages.sim_my_orders') }}
                    </button>
                @endif

                <button @click="activeTab = 'deposit'" 
                        :class="activeTab === 'deposit' ? 'border-primary-600 text-primary-600 bg-primary-50' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300'"
                        class="whitespace-nowrap py-3 px-6 border-b-2 font-bold text-sm rounded-t-xl transition-all flex items-center gap-2">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                    {{ __('messages.add_balance_tab') }}
                </button>
                
                <button @click="activeTab = 'payments'" 
                        :class="activeTab === 'payments' ? 'border-primary-600 text-primary-600 bg-primary-50' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300'"
                        class="whitespace-nowrap py-3 px-6 border-b-2 font-bold text-sm rounded-t-xl transition-all flex items-center gap-2">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                    {{ __('messages.my_payments') }}
                </button>
            </div>

            <!-- Tab Contents -->
            @if($systemContext === 'transfers')
                <div x-show="activeTab === 'transfer'" x-transition:enter="transition ease-out duration-300" x-transition:enter-start="opacity-0 transform scale-95" x-transition:enter-end="opacity-100 transform scale-100">
                    <livewire:customer.new-transfer-request />
                </div>

                <div x-show="activeTab === 'history'" style="display: none;" x-transition:enter="transition ease-out duration-300" x-transition:enter-start="opacity-0 transform scale-95" x-transition:enter-end="opacity-100 transform scale-100">
                    <livewire:customer.request-history />
                </div>
            @endif

            @if($systemContext === 'invoices')
                <div x-show="activeTab === 'bill_payments'" x-transition:enter="transition ease-out duration-300" x-transition:enter-start="opacity-0 transform scale-95" x-transition:enter-end="opacity-100 transform scale-100">
                    <livewire:admin.bill-payments-dashboard />
                </div>
                
                <div x-show="activeTab === 'bill_history'" style="display: none;" x-transition:enter="transition ease-out duration-300" x-transition:enter-start="opacity-0 transform scale-95" x-transition:enter-end="opacity-100 transform scale-100">
                    <livewire:admin.bill-payments-history />
                </div>
            @endif

            @if($systemContext === 'sims')
                <div x-show="activeTab === 'sim_buy'" x-transition:enter="transition ease-out duration-300" x-transition:enter-start="opacity-0 transform scale-95" x-transition:enter-end="opacity-100 transform scale-100">
                    <livewire:sim.buy-package />
                </div>

                <div x-show="activeTab === 'sim_history'" style="display: none;" x-transition:enter="transition ease-out duration-300" x-transition:enter-start="opacity-0 transform scale-95" x-transition:enter-end="opacity-100 transform scale-100">
                    <livewire:sim.orders />
                </div>
            @endif

            <div x-show="activeTab === 'deposit'" style="display: none;" x-transition:enter="transition ease-out duration-300" x-transition:enter-start="opacity-0 transform scale-95" x-transition:enter-end="opacity-100 transform scale-100">
                <livewire:customer.deposit-funds />
            </div>

            <div x-show="activeTab === 'payments'" style="display: none;" x-transition:enter="transition ease-out duration-300" x-transition:enter-start="opacity-0 transform scale-95" x-transition:enter-end="opacity-100 transform scale-100">
                <livewire:customer.customer-payments />
            </div>
        </div>
    </div>
</x-app-layout>
