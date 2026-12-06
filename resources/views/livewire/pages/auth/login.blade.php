<x-guest-layout>
    <div class="mb-8 text-center">
        <h2 class="text-2xl font-black text-slate-800">
            {{ __('تسجيل الدخول') }}
        </h2>
        <p class="text-sm text-slate-500 mt-2">مرحباً بك مجدداً في نظام {{ \App\Support\Brand::agency()?->name ?? 'Teacher VC' }}</p>
    </div>

    <!-- Session Status -->
    <x-auth-session-status class="mb-4" :status="session('status')" />

    <form action="{{ route('login') }}" method="POST" id="login-form">
        @csrf
        <!-- Username -->
        <div>
            <x-input-label for="username" :value="__('messages.login_username_or_email')" class="text-slate-700 font-bold" />
            <input id="username" class="block mt-2 w-full bg-slate-50 text-slate-800 font-semibold rounded-xl border-none focus:ring-2 focus:ring-primary-500 px-4 py-3.5 transition" type="text" name="username" value="{{ old('username') }}" required autofocus autocomplete="username" />
            <x-input-error :messages="$errors->get('username')" class="mt-2 text-rose-500" />
        </div>

        <div class="mt-5">
            <div class="flex justify-between items-center mb-2">
                <x-input-label for="password" :value="__('كلمة المرور')" class="text-slate-700 font-bold mb-0" />
                @if (Route::has('password.request'))
                    <a class="text-xs font-bold text-primary-600 hover:text-primary-700 transition" href="{{ route('password.request', \App\Support\Brand::linkParams()) }}">
                        {{ __('نسيت الكلمة؟') }}
                    </a>
                @endif
            </div>
            <div class="relative">
                <input type="password" id="password" name="password" required autocomplete="current-password" class="block w-full bg-slate-50 text-slate-800 font-semibold rounded-xl border-none focus:ring-2 focus:ring-primary-500 pl-4 pr-12 py-3.5 transition text-right" dir="auto" />
                <button type="button" onclick="togglePassword()" class="absolute inset-y-0 right-0 pr-4 pl-3 flex items-center text-slate-400 hover:text-slate-600 transition">
                    <!-- Eye (Show) -->
                    <svg id="eye-show" class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path></svg>
                    <!-- Eye Slash (Hide) -->
                    <svg id="eye-hide" class="w-5 h-5 hidden" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.542-7a9.978 9.978 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.542 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21"></path></svg>
                </button>
            </div>
            <x-input-error :messages="$errors->get('password')" class="mt-2 text-rose-500" />
        </div>

        <!-- Remember Me -->
        <div class="block mt-5">
            <label for="remember" class="inline-flex items-center cursor-pointer">
                <input id="remember" type="checkbox" class="rounded border-slate-300 text-primary-600 shadow-sm focus:ring-primary-500 w-5 h-5" name="remember" {{ old('remember') ? 'checked' : '' }}>
                <span class="ms-2 text-sm font-bold text-slate-600">{{ __('تذكرني في المرات القادمة') }}</span>
            </label>
        </div>

        <div class="mt-8">
            <button type="submit" id="login-btn" class="w-full py-4 bg-gradient-to-r from-primary-600 to-accent-600 hover:from-primary-700 hover:to-accent-700 text-white rounded-xl font-black text-lg shadow-soft transition-transform hover:-translate-y-1 flex justify-center items-center">
                <span id="login-text">{{ __('تسجيل الدخول') }}</span>
                <span id="login-spinner" class="hidden flex items-center">
                    <svg class="animate-spin ml-2 h-5 w-5 text-white" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                    </svg>
                    جاري التحقق...
                </span>
            </button>
        </div>
    </form>

    {{-- «إنشاء حساب» (email + password): a view-only account to see our services and prices; ours only, never under an agency's brand --}}
    @if(!\App\Support\Brand::agency())
        <div class="mt-6 flex items-center gap-3 text-xs font-bold text-slate-400">
            <span class="h-px flex-1 bg-slate-200"></span>{{ __('messages.login_no_account') }}<span class="h-px flex-1 bg-slate-200"></span>
        </div>
        <a href="{{ route('register') }}"
            class="mt-4 w-full flex items-center justify-center gap-2 py-3.5 rounded-xl bg-white border-2 border-slate-200 hover:border-slate-300 hover:bg-slate-50 text-slate-700 font-black transition">
            ✉️ <span>{{ __('messages.login_register_button') }}</span>
        </a>
        <p class="mt-2 text-center text-[11px] font-semibold text-slate-400 leading-relaxed">{{ __('messages.login_register_hint') }}</p>
    @endif

    {{-- Public SIM balance check (no login needed) --}}
    <a href="{{ route('sims.balance', \App\Support\Brand::linkParams()) }}"
        class="mt-6 flex items-center justify-between gap-3 p-4 rounded-2xl bg-primary-50 hover:bg-primary-100 border border-primary-100 transition group">
        <span class="flex items-center gap-3">
            <span class="w-10 h-10 shrink-0 rounded-xl bg-white text-primary-600 flex items-center justify-center shadow-sm">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8.111 16.404a5.5 5.5 0 017.778 0M12 20h.01m-7.08-7.071c3.904-3.905 10.236-3.905 14.141 0M1.394 9.393c5.857-5.857 15.355-5.857 21.213 0"></path></svg>
            </span>
            <span class="text-sm font-black text-primary-700 leading-snug">{{ __('messages.sim_public_login_link') }}</span>
        </span>
        <svg class="w-5 h-5 shrink-0 text-primary-400 group-hover:text-primary-600 rtl:-scale-x-100 transition" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path></svg>
    </a>

    <script>
        function togglePassword() {
            var passInput = document.getElementById('password');
            var eyeShow = document.getElementById('eye-show');
            var eyeHide = document.getElementById('eye-hide');
            if (passInput.type === 'password') {
                passInput.type = 'text';
                eyeShow.classList.add('hidden');
                eyeHide.classList.remove('hidden');
            } else {
                passInput.type = 'password';
                eyeShow.classList.remove('hidden');
                eyeHide.classList.add('hidden');
            }
        }
    </script>
</x-guest-layout>
