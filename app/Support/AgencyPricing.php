<?php

namespace App\Support;

use App\Models\Agency;
use App\Models\AgencyPackagePrice;
use App\Models\AgencyPriceLevel;
use App\Models\SimPackage;
use App\Models\User;

/**
 * The agent's own prices for his users (owner's request, 2026-12-05): we charge the agent his price (his wholesale
 * price when his account is «حساب جملة»), and his users pay the price HE sets — he keeps the difference.
 *  - a user's price: his category's price for the package, else the agency's general price, else our normal price;
 *  - the agent's difference (user's price − his cost) is added to his balance with each order (taken back if the
 *    order is refunded); a price below his cost is his choice, the difference then comes from his balance.
 * Applies to an agency's users only (never its owner, who is our customer), when the agency has an owner.
 */
class AgencyPricing
{
    /** agency id => ['default' => level id|null, 'levels' => [level id => [package id => price]]] */
    protected static array $cache = [];

    /**
     * The agent paid for this account's orders (its agency's owner), or null: not an agency user, or its owner's
     * account was deleted (his users then pay our prices; deleting an owner is refused in «إدارة المستخدمين»)
     */
    public static function agentIdFor(?User $buyer): ?int
    {
        if (!$buyer || !$buyer->isAgencyMember() || !$buyer->agency->owner_user_id) {
            return null;
        }

        return $buyer->agency->owner?->id;
    }

    /** The agent's price for this user of his, or null when he set none (our price applies) */
    public static function priceFor(SimPackage $package, User $buyer, bool $fresh = false): ?float
    {
        if (static::agentIdFor($buyer) === null) {
            return null;
        }

        $table = static::table($buyer->agency, $fresh);
        $own = $buyer->agency_price_level_id ? ($table['levels'][(int) $buyer->agency_price_level_id][$package->id] ?? null) : null;
        $general = $table['default'] ? ($table['levels'][$table['default']][$package->id] ?? null) : null;

        return $own ?? $general;
    }

    /** All of an agency's prices, read once per request (or right now with $fresh, e.g. when an order is charged) */
    public static function table(Agency $agency, bool $fresh = false): array
    {
        if (!$fresh && isset(static::$cache[$agency->id])) {
            return static::$cache[$agency->id];
        }

        $levels = AgencyPriceLevel::where('agency_id', $agency->id)->get(['id', 'is_default']);
        $table = ['default' => $levels->firstWhere('is_default', true)?->id, 'levels' => $levels->mapWithKeys(fn ($l) => [$l->id => []])->all()];
        AgencyPackagePrice::whereIn('agency_price_level_id', $levels->pluck('id'))
            ->get(['agency_price_level_id', 'sim_package_id', 'price'])
            ->each(function (AgencyPackagePrice $row) use (&$table) {
                $table['levels'][$row->agency_price_level_id][$row->sim_package_id] = (float) $row->price;
            });

        return static::$cache[$agency->id] = $table;
    }

    /** The agency's general category (every user without one of his own), created the first time it is needed */
    public static function defaultLevel(Agency $agency): AgencyPriceLevel
    {
        return AgencyPriceLevel::firstOrCreate(
            ['agency_id' => $agency->id, 'is_default' => true],
            ['name' => __('messages.agency_prices_general', [], 'ar')]
        );
    }

    public static function forget(): void
    {
        static::$cache = [];
    }
}
