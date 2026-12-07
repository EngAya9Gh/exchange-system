@props(['maxWidth' => 'sm:max-w-md', 'padding' => 'px-10 py-10'])
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() == 'ar' ? 'rtl' : 'ltr' }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        {{-- Title, icon and installed app: the agency's brand for its users, ours otherwise --}}
        @include('partials.brand-head', ['fallbackTitle' => 'نظام الحوالات'])

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">

        <!-- Scripts -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])
        <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

        <script>
            if ('serviceWorker' in navigator) {
                window.addEventListener('load', () => {
                    navigator.serviceWorker.register('/sw.js');
                });
            }
        </script>
    </head>
    <body class="font-sans text-slate-900 antialiased bg-[#f8f9fc] min-h-screen" style="font-family: 'Cairo', sans-serif;">
        <div class="min-h-screen flex flex-col sm:justify-center items-center pt-6 sm:pt-0 relative overflow-hidden bg-slate-50/50">
            
            <!-- Decorative Glows (Far Back): brand tones, so an agency's page glows in its own color -->
            <div class="absolute inset-0 overflow-hidden pointer-events-none -z-20">
                <div class="absolute top-[0%] left-[-5%] w-[30%] h-[30%] rounded-full bg-gradient-to-br from-primary-400 to-accent-300 blur-[80px] opacity-70 animate-pulse" style="animation-duration: 10s;"></div>
                <div class="absolute bottom-[-10%] right-[-10%] w-[40%] h-[40%] rounded-full bg-gradient-to-br {{ \App\Support\Brand::agency()?->palette() ? 'from-accent-400 to-primary-300' : 'from-pink-400 to-orange-400' }} blur-[80px] opacity-80"></div>
            </div>

            <!-- Full Screen Glass Layer -->
            <div class="absolute inset-0 bg-white/1 backdrop-blur-[20px] -z-10 pointer-events-none border-t border-white/50"></div>

            <div class="flex justify-center items-center mb-6 relative z-20 w-full {{ $maxWidth ?? 'sm:max-w-md' }}">
                @auth
                <div class="absolute left-0 top-1/2 -translate-y-1/2">
                    <a href="{{ route('force-logout') }}" class="text-sm font-bold text-red-600 hover:text-red-800 bg-red-50 hover:bg-red-100 px-3 py-2 sm:px-4 sm:py-2 rounded-xl transition flex items-center gap-2 shadow-sm">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"></path>
                        </svg>
                        <span class="hidden sm:inline">{{ __('messages.logout_button') ?? 'تسجيل الخروج' }}</span>
                    </a>
                </div>
                @endauth
                {{-- Our logo opens our rates; an agency's (its users have no transfers) opens its sign-in page --}}
                <a href="{{ \App\Support\Brand::agency() ? route('login', \App\Support\Brand::linkParams()) : url('/ar/rates') }}">
                    <x-brand-logo class="h-28 drop-shadow-md hover:scale-105 transition-transform duration-300 cursor-pointer" />
                </a>
            </div>

            <!-- Inner form container with subtle borders -->
            <div class="w-full {{ $maxWidth ?? 'sm:max-w-md' }} mt-2 {{ $padding ?? 'px-10 py-10' }} bg-white/50 shadow-[0_8px_32px_rgba(0,0,0,0.05)] border border-white/60 sm:rounded-[32px] relative z-10">
                {{ $slot }}
            </div>
        </div>
        <script>
            document.addEventListener('livewire:init', () => {
                Livewire.hook('request', ({ fail }) => {
                    fail(({ status, preventDefault }) => {
                        if (status === 500) {
                            preventDefault();
                            Swal.fire({
                                icon: 'error',
                                title: "{{ __('messages.system_error') }}",
                                text: "{{ __('messages.system_error_description') }}",
                                confirmButtonText: "{{ __('messages.ok') }}",
                                confirmButtonColor: '#3b82f6',
                            });
                        } else if (status === 419) {
                            preventDefault();
                            Swal.fire({
                                icon: 'warning',
                                title: "{{ __('messages.session_expired') }}",
                                text: "{{ __('messages.session_expired_description') }}",
                                confirmButtonText: "{{ __('messages.reload_page') }}",
                                confirmButtonColor: '#3b82f6',
                            }).then((result) => {
                                window.location.reload();
                            });
                        } else if (status === 403) {
                            preventDefault();
                            Swal.fire({
                                icon: 'error',
                                title: "{{ __('messages.unauthorized') }}",
                                text: "{{ __('messages.unauthorized_description') }}",
                                confirmButtonText: "{{ __('messages.ok') }}",
                                confirmButtonColor: '#ef4444',
                            });
                        }
                    });
                });
            });
        </script>
        {{-- «خليك أول من يعرف»: notifications on this phone/computer (signed-in accounts only) --}}
        <x-push-prompt />
    </body>
</html>
