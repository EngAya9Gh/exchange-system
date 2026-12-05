<?php

namespace App\Support;

use App\Models\Agency;
use App\Models\User;

/**
 * Whose name, logo and WhatsApp number the page shows: the viewer's agency («وكالة») or ours.
 *  - logged in: the user's own agency (none → ours, whatever link he came from);
 *  - guest: the agency whose link (/a/{slug}) he opened, remembered in a cookie.
 * Receipts use the brand of the user the document belongs to (Brand::of).
 */
class Brand
{
    public const COOKIE = 'agency';
    public const DEFAULT_NAME = 'Teacher VC';
    public const DEFAULT_WHATSAPP = '905392065497';

    protected static array $bySlug = [];

    public static function agency(): ?Agency
    {
        if ($user = auth()->user()) {
            return static::of($user);
        }

        return static::guestAgency();
    }

    /** The agency of a guest who came through an agency link (also attached to the account he registers) */
    public static function guestAgency(): ?Agency
    {
        // ?a={slug} on a shared public page (e.g. the balance-check link an agency user sends to his customers)
        $slug = (string) (request()->query('a') ?: request()->cookie(self::COOKIE, ''));
        if ($slug === '' || !preg_match('/^[a-z0-9-]+$/', $slug)) {
            return null;
        }

        return static::$bySlug[$slug] ??= Agency::where('slug', $slug)->first();
    }

    /** The agency of this account (kept while it is disabled: its users never see our brand) */
    public static function of(?User $user): ?Agency
    {
        return $user?->agency_id ? $user->agency : null;
    }

    public static function name(?Agency $agency = null, bool $resolve = true): string
    {
        $agency ??= $resolve ? static::agency() : null;

        return $agency?->name ?: (string) config('app.name', self::DEFAULT_NAME);
    }

    /** wa.me digits */
    public static function whatsapp(?Agency $agency = null, bool $resolve = true): string
    {
        $agency ??= $resolve ? static::agency() : null;

        return $agency?->whatsapp ?: self::DEFAULT_WHATSAPP;
    }

    public static function forgetCache(): void
    {
        static::$bySlug = [];
    }
}
