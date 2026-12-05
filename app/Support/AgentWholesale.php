<?php

namespace App\Support;

use App\Models\Agency;
use App\Models\AgencyWholesalePrice;
use App\Models\SimPackage;
use App\Models\User;

/**
 * A special wholesale price per agent (owner's request, 2026-12-05): the general wholesale price of each package
 * (sim_packages.wholesale_price, «حساب جملة») stays the default for everyone; for one agency we may give its owner
 * his own price on some packages instead. Kept on the agency, so it ends when he stops owning it and goes to whoever
 * owns it next. Applies to the owner's own orders and to his cost on his users' orders (SimPackage::ourPriceFor).
 */
class AgentWholesale
{
    /** user id => [package id => price], read once per request */
    protected static array $cache = [];

    /** @return array<int, float> package id => this account's special price (empty: not an agency's owner, or none set) */
    public static function pricesFor(User $user, bool $fresh = false): array
    {
        if (!$user->id) {
            return [];
        }
        if (!$fresh && array_key_exists($user->id, static::$cache)) {
            return static::$cache[$user->id];
        }

        $agencyId = Agency::where('owner_user_id', $user->id)->value('id');

        return static::$cache[$user->id] = $agencyId ? static::pricesOfAgency((int) $agencyId) : [];
    }

    /** @return array<int, float> package id => price */
    public static function pricesOfAgency(int $agencyId): array
    {
        return AgencyWholesalePrice::where('agency_id', $agencyId)
            ->pluck('price', 'sim_package_id')
            ->map(fn ($price) => (float) $price)
            ->all();
    }

    public static function priceFor(SimPackage $package, User $user, bool $fresh = false): ?float
    {
        return static::pricesFor($user, $fresh)[$package->id] ?? null;
    }

    public static function forget(): void
    {
        static::$cache = [];
    }
}
