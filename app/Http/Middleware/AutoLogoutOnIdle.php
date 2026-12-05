<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use App\Support\Brand;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class AutoLogoutOnIdle
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (Auth::check() && !Auth::viaRemember()) {
            $lastActivity = session('last_activity_timestamp');
            $idleTimeout = config('session.lifetime') * 60; // Uses SESSION_LIFETIME from .env (currently 720 minutes = 12 hours)

            if ($lastActivity && (time() - $lastActivity) > $idleTimeout) {
                // An agency's user goes back to his agency's sign-in page
                $loginUrl = Brand::loginUrl(Auth::user());
                Auth::logout();
                session()->flush();

                return redirect($loginUrl)->with('status', 'تم تسجيل خروجك تلقائياً لعدم النشاط.');
            }

            session(['last_activity_timestamp' => time()]);
        }

        return $next($request);
    }
}
