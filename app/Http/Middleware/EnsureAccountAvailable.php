<?php

namespace App\Http\Middleware;

use App\Support\Brand;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Signs out an account that became unavailable while logged in (deactivated, or its agency disabled by the admin),
 * and tells it who to contact on the login page.
 */
class EnsureAccountAvailable
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user && !$user->isAvailable()) {
            $message = $user->unavailableMessage();
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            // On his agency's sign-in page if he belongs to one (its number, never ours)
            return redirect(Brand::loginUrl($user))->withErrors(['username' => $message]);
        }

        return $next($request);
    }
}
