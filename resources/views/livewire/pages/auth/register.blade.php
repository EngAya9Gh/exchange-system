<?php

use App\Models\User;
use App\Notifications\NewViewOnlyAccountNotification;
use App\Support\Brand;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

/**
 * «إنشاء حساب» (owner's request, 2026-12-06): a visitor registers with his email (Gmail) and a password, to see our
 * services at retail prices before we open an account for him. The account is view only (User::isViewOnly): it places
 * nothing until our team activates it in «إدارة المستخدمين». Ours only: never under an agency's brand.
 */
new #[Layout('layouts.guest')] class extends Component {
    /** New accounts one connection may open per hour */
    public const PER_HOUR = 5;

    public string $name = '';
    public string $email = '';
    public string $password = '';
    public string $password_confirmation = '';

    public function mount(): void
    {
        // An agency's link: its own users are opened by the agency, not here
        if (Brand::guestAgency()) {
            $this->redirect(route('login', Brand::linkParams()));
        }
    }

    public function register(): void
    {
        $this->email = Str::lower(trim($this->email));
        $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ], [
            'email.unique' => __('messages.register_email_taken'),
            'password.confirmed' => __('messages.register_password_mismatch'),
            'password.min' => __('messages.register_password_short'),
        ]);

        $key = 'register:' . request()->ip();
        if (RateLimiter::tooManyAttempts($key, self::PER_HOUR)) {
            $this->addError('email', __('messages.register_too_many'));
            return;
        }
        RateLimiter::hit($key, 3600);

        $user = DB::transaction(function () {
            $user = User::create([
                'name' => trim($this->name),
                'username' => $this->usernameFrom($this->email),
                'email' => $this->email,
                'password' => $this->password, // hashed by the model's cast
                'role' => 'customer',
                'is_active' => true,
                'balance' => 0,
                'has_unlimited_balance' => false,
                'balance_limit' => 0,
            ]);
            $user->forceFill(['view_only' => true])->save();
            $user->assignRole('Customer');

            return $user;
        });

        $this->tellOurTeam($user);

        Auth::login($user);
        session()->regenerate();
        Cookie::queue(Cookie::forget(Brand::COOKIE)); // our own customer: our sign-in page

        $this->redirect(route('apps', absolute: false));
    }

    /** "ahmad.ali@gmail.com" → "ahmad.ali" (or "ahmad.ali2" when taken); he may sign in with it or with his email */
    protected function usernameFrom(string $email): string
    {
        $base = Str::of(Str::before($email, '@'))->lower()->replaceMatches('/[^a-z0-9._-]/', '')->limit(30, '')->toString() ?: 'user';
        $username = $base;
        for ($n = 2; User::withTrashed()->where('username', $username)->exists(); $n++) {
            $username = $base . $n;
        }

        return $username;
    }

    /** Our team: someone new to look at, and activate if he is a real customer */
    protected function tellOurTeam(User $user): void
    {
        try {
            $team = User::role('Super Admin')->get();
            if (\Spatie\Permission\Models\Permission::where('name', 'manage_users')->exists()) {
                $team = $team->merge(User::permission('manage_users')->get())->unique('id');
            }
            foreach ($team as $member) {
                $member->notify(new NewViewOnlyAccountNotification($user));
            }
        } catch (\Throwable $e) {
            Log::error('Could not tell the team about new account ' . $user->id . ': ' . $e->getMessage());
        }
    }
}; ?>

<div>
    <div class="mb-8 text-center">
        <h2 class="text-2xl font-black text-slate-800">{{ __('messages.register_title') }}</h2>
        <p class="text-sm text-slate-500 mt-2 leading-relaxed">{{ __('messages.register_subtitle') }}</p>
    </div>

    <form wire:submit="register">
        <div>
            <x-input-label for="name" :value="__('messages.register_name')" class="text-slate-700 font-bold" />
            <input wire:model="name" id="name" type="text" required autofocus autocomplete="name"
                class="block mt-2 w-full bg-slate-50 text-slate-800 font-semibold rounded-xl border-none focus:ring-2 focus:ring-primary-500 px-4 py-3.5 transition" />
            <x-input-error :messages="$errors->get('name')" class="mt-2 text-rose-500" />
        </div>

        <div class="mt-5">
            <x-input-label for="email" :value="__('messages.register_email')" class="text-slate-700 font-bold" />
            <input wire:model="email" id="email" type="email" required autocomplete="email" dir="ltr" placeholder="name@gmail.com"
                class="block mt-2 w-full bg-slate-50 text-slate-800 font-semibold rounded-xl border-none focus:ring-2 focus:ring-primary-500 px-4 py-3.5 transition text-start" />
            <x-input-error :messages="$errors->get('email')" class="mt-2 text-rose-500" />
        </div>

        <div class="mt-5">
            <x-input-label for="password" :value="__('messages.register_password')" class="text-slate-700 font-bold" />
            <input wire:model="password" id="password" type="password" required autocomplete="new-password"
                class="block mt-2 w-full bg-slate-50 text-slate-800 font-semibold rounded-xl border-none focus:ring-2 focus:ring-primary-500 px-4 py-3.5 transition" />
            <x-input-error :messages="$errors->get('password')" class="mt-2 text-rose-500" />
        </div>

        <div class="mt-5">
            <x-input-label for="password_confirmation" :value="__('messages.register_password_confirm')" class="text-slate-700 font-bold" />
            <input wire:model="password_confirmation" id="password_confirmation" type="password" required autocomplete="new-password"
                class="block mt-2 w-full bg-slate-50 text-slate-800 font-semibold rounded-xl border-none focus:ring-2 focus:ring-primary-500 px-4 py-3.5 transition" />
        </div>

        <div class="mt-8">
            <button type="submit" wire:loading.attr="disabled" wire:target="register"
                class="w-full py-4 bg-gradient-to-r from-primary-600 to-accent-600 hover:from-primary-700 hover:to-accent-700 text-white rounded-xl font-black text-lg shadow-soft transition-transform hover:-translate-y-1 disabled:opacity-60">
                {{ __('messages.register_submit') }}
            </button>
        </div>

        <p class="mt-6 text-center text-sm text-slate-500 font-bold">
            {{ __('messages.register_have_account') }}
            <a href="{{ route('login') }}" class="text-primary-600 hover:text-primary-700 transition">{{ __('messages.register_login_link') }}</a>
        </p>
    </form>
</div>
