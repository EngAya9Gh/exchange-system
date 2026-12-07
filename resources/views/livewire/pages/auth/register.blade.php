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

    /**
     * «رقم الهاتف مع رمز الدولة» (required, 2026-12-07): code => [flag, digits after the code (min, max), first digit, example].
     * Any other country: its full number starting with + (e.g. +4915112345678).
     */
    public const COUNTRIES = [
        '90' => ['🇹🇷', 10, 10, '5', '5XX XXX XX XX'],
        '963' => ['🇸🇾', 9, 9, '9', '9XX XXX XXX'],
        '20' => ['🇪🇬', 10, 10, '1', '1XX XXX XXXX'],
        '964' => ['🇮🇶', 10, 10, '7', '7XX XXX XXXX'],
        '962' => ['🇯🇴', 9, 9, '7', '7X XXX XXXX'],
        '961' => ['🇱🇧', 7, 8, null, 'XX XXX XXX'],
        '966' => ['🇸🇦', 9, 9, '5', '5X XXX XXXX'],
        '971' => ['🇦🇪', 9, 9, '5', '5X XXX XXXX'],
        '965' => ['🇰🇼', 8, 8, null, 'XXXX XXXX'],
        '974' => ['🇶🇦', 8, 8, null, 'XXXX XXXX'],
        '973' => ['🇧🇭', 8, 8, null, 'XXXX XXXX'],
        '968' => ['🇴🇲', 8, 8, null, 'XXXX XXXX'],
        '970' => ['🇵🇸', 9, 9, '5', '5X XXX XXXX'],
        '967' => ['🇾🇪', 9, 9, '7', '7XX XXX XXX'],
        '249' => ['🇸🇩', 9, 9, null, 'XX XXX XXXX'],
        '218' => ['🇱🇾', 9, 9, '9', '9X XXX XXXX'],
        '213' => ['🇩🇿', 9, 9, null, 'XXX XX XX XX'],
        '212' => ['🇲🇦', 9, 9, null, 'XXX XX XX XX'],
        '216' => ['🇹🇳', 8, 8, null, 'XX XXX XXX'],
        '49' => ['🇩🇪', 10, 11, '1', '15X XXXXXXXX'],
        '31' => ['🇳🇱', 9, 9, '6', '6 XXXX XXXX'],
        '46' => ['🇸🇪', 9, 9, '7', '7X XXX XX XX'],
        '43' => ['🇦🇹', 10, 13, '6', '6XX XXXXXXX'],
        '45' => ['🇩🇰', 8, 8, null, 'XX XX XX XX'],
        '47' => ['🇳🇴', 8, 8, null, 'XXX XX XXX'],
        '33' => ['🇫🇷', 9, 9, null, '6 XX XX XX XX'],
        '32' => ['🇧🇪', 9, 9, '4', '4XX XX XX XX'],
        '41' => ['🇨🇭', 9, 9, '7', '7X XXX XX XX'],
        '44' => ['🇬🇧', 10, 10, '7', '7XXX XXXXXX'],
        '1' => ['🇺🇸', 10, 10, null, 'XXX XXX XXXX'],
    ];

    public string $name = '';
    public string $email = '';
    public string $phone_country = '90';
    public string $phone = '';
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
            'phone_country' => ['required', 'string', \Illuminate\Validation\Rule::in(array_map('strval', array_keys(self::COUNTRIES)))],
            'phone' => ['required', 'string', 'max:30'],
        ], [
            'phone.required' => __('messages.register_phone_required'),
            'email.unique' => __('messages.register_email_taken'),
            'password.confirmed' => __('messages.register_password_mismatch'),
            'password.min' => __('messages.register_password_short'),
        ]);

        $phone = self::internationalPhone($this->phone_country, $this->phone);
        if ($phone === null) {
            $this->addError('phone', __('messages.register_phone_invalid', ['example' => "\u{2066}+" . $this->phone_country . ' ' . self::COUNTRIES[$this->phone_country][4] . "\u{2069}"]));
            return;
        }
        if (self::phoneTaken($phone)) {
            $this->addError('phone', __('messages.register_phone_taken'));
            return;
        }

        $key = 'register:' . request()->ip();
        if (RateLimiter::tooManyAttempts($key, self::PER_HOUR)) {
            $this->addError('email', __('messages.register_too_many'));
            return;
        }
        RateLimiter::hit($key, 3600);

        $user = DB::transaction(function () use ($phone) {
            $user = User::create([
                'name' => trim($this->name),
                'username' => $this->usernameFrom($this->email),
                'email' => $this->email,
                'phone' => $phone,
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

    /**
     * The number as "+<code><number>" (what WhatsApp and our team use), or null when it is not one.
     * "0555 123 45 67" / "555 123 45 67" / "905551234567" with 🇹🇷 +90 → "+905551234567";
     * a number typed with + or 00 is taken as is, whatever code is chosen ("+49 151 1234 5678" → "+4915112345678").
     */
    public static function internationalPhone(string $country, string $input): ?string
    {
        $input = strtr(trim($input), [
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        ]);
        $international = (bool) preg_match('/^(\+|00)/', $input);
        $digits = (string) preg_replace('/\D/', '', $input);

        if ($international) {
            $digits = (string) preg_replace('/^00/', '', $digits);
            $codes = array_map('strval', array_keys(self::COUNTRIES));
            usort($codes, fn ($a, $b) => strlen($b) <=> strlen($a));
            $known = collect($codes)->first(fn ($code) => str_starts_with($digits, $code));
            if ($known === null) {
                return strlen($digits) >= 8 && strlen($digits) <= 15 ? '+' . $digits : null;
            }
            $country = $known;
            $national = substr($digits, strlen($known));
        } else {
            $national = ltrim($digits, '0');
        }

        if (!isset(self::COUNTRIES[$country])) {
            return null;
        }
        [, $min, $max, $first] = self::COUNTRIES[$country];

        // Typed with its country code but without +: "905551234567" with +90
        $length = strlen($national);
        if (($length < $min || $length > $max) && str_starts_with($national, $country)) {
            $national = ltrim(substr($national, strlen($country)), '0');
        }

        $length = strlen($national);
        if ($length < $min || $length > $max || ($first !== null && !str_starts_with($national, $first))) {
            return null;
        }

        return '+' . $country . $national;
    }

    /** Another account (an old one too) has it, written any way: +905551234567, 905551234567, 05551234567, 5551234567 */
    public static function phoneTaken(string $phone): bool
    {
        $digits = ltrim($phone, '+');
        $variants = [$phone, $digits];
        foreach (array_keys(self::COUNTRIES) as $code) {
            if (str_starts_with($digits, (string) $code)) {
                $national = substr($digits, strlen((string) $code));
                $variants[] = $national;
                $variants[] = '0' . $national;
                break;
            }
        }

        return User::withTrashed()->whereIn('phone', $variants)->exists();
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

        <div class="mt-5" x-data="{ examples: @js(array_map(fn ($c) => $c[4], $this::COUNTRIES)) }">
            <x-input-label for="phone" :value="__('messages.register_phone')" class="text-slate-700 font-bold" />
            <div class="mt-2 flex gap-2" dir="ltr">
                <select wire:model="phone_country" aria-label="{{ __('messages.register_phone_country') }}"
                    class="shrink-0 w-32 bg-slate-50 text-slate-800 font-bold rounded-xl border-none focus:ring-2 focus:ring-primary-500 px-3 py-3.5 transition">
                    @foreach ($this::COUNTRIES as $code => $country)
                        <option value="{{ $code }}">{{ $country[0] }} +{{ $code }}</option>
                    @endforeach
                </select>
                <input wire:model="phone" id="phone" type="tel" inputmode="tel" required autocomplete="tel-national" maxlength="30"
                    :placeholder="examples[$wire.phone_country] ?? ''"
                    class="block min-w-0 flex-1 bg-slate-50 text-slate-800 font-semibold rounded-xl border-none focus:ring-2 focus:ring-primary-500 px-4 py-3.5 transition text-left tracking-wide" />
            </div>
            <p class="mt-1.5 text-xs text-slate-500 leading-relaxed">{{ __('messages.register_phone_hint') }}</p>
            <x-input-error :messages="$errors->get('phone')" class="mt-2 text-rose-500" />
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
