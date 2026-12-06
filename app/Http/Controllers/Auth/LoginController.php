<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Support\Brand;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Validation\ValidationException;
use Illuminate\Http\RedirectResponse;

class LoginController extends Controller
{
    /**
     * Handle an incoming authentication request.
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'username' => ['required', 'string'],
            'password' => ['required', 'string'],
        ]);

        $remember = $request->boolean('remember');

        // Username, or the email an account registered with («إنشاء حساب»)
        $login = trim((string) $request->input('username'));
        $credentials = str_contains($login, '@')
            ? ['email' => \Illuminate\Support\Str::lower($login), 'password' => (string) $request->input('password')]
            : ['username' => $login, 'password' => (string) $request->input('password')];

        if (!Auth::attempt($credentials, $remember)) {
            throw ValidationException::withMessages([
                'username' => 'بيانات الدخول غير صحيحة. يرجى التأكد من اسم المستخدم وكلمة المرور.',
            ]);
        }

        $request->session()->regenerate();

        $user = Auth::user();

        // A deactivated account, or one of a disabled agency: who to contact (never «موقوف»)
        if (!$user->isAvailable()) {
            $message = $user->unavailableMessage();
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            throw ValidationException::withMessages(['username' => $message]);
        }

        // Remember on this browser whether the account belongs to an agency, so that when his session ends he is
        // sent to his agency's sign-in page; anyone else (our customers, our staff) to ours
        $agency = Brand::of($user);
        Cookie::queue($agency
            ? Cookie::make(Brand::COOKIE, $agency->slug, 60 * 24 * 365)
            : Cookie::forget(Brand::COOKIE));

        if ($user->hasAnyRole(['Super Admin', 'Agent'])) {
            return redirect(route('admin.dashboard', absolute: false));
        }

        return redirect(route('apps', absolute: false));
    }
}
