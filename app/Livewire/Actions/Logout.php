<?php

namespace App\Livewire\Actions;

use App\Support\Brand;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;

class Logout
{
    /**
     * Log the current user out of the application.
     *
     * @return string where to sign in again: the agency's sign-in page for its users, ours otherwise
     */
    public function __invoke(): string
    {
        $loginUrl = Brand::loginUrl(Auth::guard('web')->user());

        Auth::guard('web')->logout();

        Session::invalidate();
        Session::regenerateToken();

        return $loginUrl;
    }
}
