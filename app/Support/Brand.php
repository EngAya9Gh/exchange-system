<?php

namespace App\Support;

use App\Models\Agency;
use App\Models\User;
use Livewire\Livewire;

/**
 * Whose name, logo and WhatsApp number the page shows: the viewer's agency («وكالة») or ours.
 *  - logged in: the user's own agency (none → ours, whatever link he came from);
 *  - guest: only the page opened through the agency's link (/a/{slug} → /login?a={slug}); our plain addresses
 *    (/login …) always show ours, whoever used this browser before.
 * The cookie only remembers that the last account signed in here belonged to an agency, so that once his
 * session ends he is sent back to his agency's sign-in page rather than ours (Brand::loginUrl).
 * Receipts use the brand of the user the document belongs to (Brand::of).
 */
class Brand
{
    public const COOKIE = 'agency';
    public const DEFAULT_NAME = 'Teacher VC';
    /** wa.me digits: country code + number, no "+" (Greece, +30 694 523 2316, since 2026-12-11) */
    public const DEFAULT_WHATSAPP = '306945232316';

    protected static array $bySlug = [];

    public static function agency(): ?Agency
    {
        if ($user = auth()->user()) {
            return static::of($user);
        }

        return static::guestAgency();
    }

    /** The agency of a guest who opened its link (also attached to the account he registers) */
    public static function guestAgency(): ?Agency
    {
        return static::bySlug(static::guestSlug());
    }

    /**
     * ?a={slug} on the page's address (the agency's sign-in link, or a public page it shares such as the balance
     * check). A Livewire update has no query of its own: the page it was sent from (our own site) gives it.
     */
    protected static function guestSlug(): string
    {
        $request = request();
        $slug = $request->query('a');
        if (($slug === null || $slug === '') && Livewire::isLivewireRequest()) {
            $referer = (string) $request->headers->get('referer', '');
            if ($referer !== '' && parse_url($referer, PHP_URL_HOST) === $request->getHost()) {
                parse_str((string) parse_url($referer, PHP_URL_QUERY), $query);
                $slug = $query['a'] ?? null;
            }
        }

        return is_string($slug) ? $slug : '';
    }

    /** The agency of the last account that signed in on this browser (none, or not an agency's → null) */
    public static function rememberedAgency(): ?Agency
    {
        $slug = request()->cookie(self::COOKIE);

        return static::bySlug(is_string($slug) ? $slug : '');
    }

    /**
     * Where to sign in again after signing out or when the session ended: the agency's sign-in page for its
     * users, ours for everyone else. With no account at hand, the one remembered on this browser decides.
     */
    public static function loginUrl(?User $user = null): string
    {
        $agency = $user ? static::of($user) : static::rememberedAgency();

        return route('login', $agency ? ['a' => $agency->slug] : []);
    }

    /** ['a' => slug] for links between the sign-in pages, so a page opened through an agency's link keeps its brand */
    public static function linkParams(): array
    {
        $agency = static::agency();

        return $agency ? ['a' => $agency->slug] : [];
    }

    protected static function bySlug(string $slug): ?Agency
    {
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
